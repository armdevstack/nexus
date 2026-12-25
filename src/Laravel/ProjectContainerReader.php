<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;

/**
 * Reads once what Laravel's service container builds in the project: the bindings its classes
 * register, its service providers among them, and what each of its facades stands for.
 */
final readonly class ProjectContainerReader
{
    /**
     * What a file that may declare a `#[Bind]` or a `#[BindWhen]` attribute spells.
     */
    private const string BIND_ATTRIBUTE_MENTIONS = '/\bBind(?:When)?\s*\(/';

    /**
     * What a file must spell to be worth parsing for bindings.
     */
    private const string BINDING_MENTIONS = '/(?:->|::)\s*(?:bind|bindIf|singleton|singletonIf|scoped|scopedIf|instance|alias)\s*\(|\$(?:bindings|singletons)\b/i';

    /**
     * @param ClassSource $source reads the declarations of the classes
     * @param Bindings $bindings finds the bindings in a declaration
     * @param Facades $facades tells a facade and what it stands for
     */
    public function __construct(
        private ClassSource $source,
        private Bindings $bindings,
        private Facades $facades,
    ) {}

    /**
     * Notes a binding whose name Nexus cannot read, the names other than a class whose classes
     * it cannot all read, each once for the place that binds them, a list of bindings it
     * cannot read, and a facade whose accessor it cannot read: calls on the objects they give
     * are not followed.
     */
    public function read(ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): ProjectContainer
    {
        $bindings = [];
        $facades = [];

        foreach ($classes->all() as $class) {
            foreach ($classes->composition($class) as $part) {
                array_push($bindings, ...$this->bindingsOf($part, $class->name, $project, $diagnostics));
            }

            $facades += $this->facadeOf($class, $classes, $project, $diagnostics);
        }

        $this->noteUnread($bindings, $diagnostics);

        // The container reads the attributes of a name only when nothing else binds it.
        return new ProjectContainer($this->byName($bindings) + $this->byName($this->attributeBindings($classes, $project)), $facades);
    }

    /**
     * @return list<Binding> the bindings the `#[Bind]` attributes of the classes and the
     *                       interfaces of the project declare
     */
    private function attributeBindings(ClassIndex $classes, Project $project): array
    {
        $bindings = [];

        foreach ([...$classes->all(), ...$classes->interfaces()] as $class) {
            $declaration = $this->source->declarationMentioning($project, $class, self::BIND_ATTRIBUTE_MENTIONS);
            array_push($bindings, ...$declaration === null ? [] : $this->bindings->declared($declaration, $class->location->file));
        }

        return $bindings;
    }

    /**
     * Notes a list of bindings the part gives a provider's property that Nexus cannot read.
     *
     * @param ClassInfo $part the class, or a trait it uses, whose code registers the bindings
     * @param string $class the class, which `self` and `static` name in the part
     *
     * @return list<Binding>
     */
    private function bindingsOf(ClassInfo $part, string $class, Project $project, DiagnosticScope $diagnostics): array
    {
        $file = $part->location->file;
        $declaration = $this->source->declarationMentioning($project, $part, self::BINDING_MENTIONS);

        if ($declaration === null) {
            return [];
        }

        foreach ($this->bindings->unreadLists($declaration, $file) as $property => $location) {
            $diagnostics->notice("Cannot read what \${$property} lists; calls on what it binds are not followed.", $location);
        }

        return $this->bindings->in($declaration, $file, $class);
    }

    /**
     * @param list<Binding> $bindings
     *
     * @return array<string, list<string>> each name => what every binding of it builds, as the
     *                                     project may register one in place of another
     */
    private function byName(array $bindings): array
    {
        $byName = [];

        foreach ($bindings as $binding) {
            if ($binding->name !== null) {
                $byName[$binding->name] = array_values(array_unique([...$byName[$binding->name] ?? [], ...$binding->concretes]));
            }
        }

        return $byName;
    }

    /**
     * Notes the bindings Nexus cannot read, in the order the code registers them, once for
     * each place: a loop binds a name for each entry of an array in one place.
     *
     * @param list<Binding> $bindings
     */
    private function noteUnread(array $bindings, DiagnosticScope $diagnostics): void
    {
        $unread = [];

        foreach ($bindings as $binding) {
            $place = "{$binding->location->file}:{$binding->location->line}";
            $unread[$place] ??= [$binding->location, false, []];
            $unread[$place][1] = $unread[$place][1] || $binding->name === null;
            $unread[$place][2] = [...$unread[$place][2], ...($binding->name !== null && ! $binding->isRead && ! $binding->isClass ? [$binding->name] : [])];
        }

        foreach ($unread as [$location, $unnamed, $names]) {
            if ($unnamed) {
                $diagnostics->notice('Cannot read the name this binds in the service container; calls on what it builds are not followed.', $location);
            }

            if ($names !== []) {
                $diagnostics->notice('Cannot read every class the service container builds for ' . self::listed(array_values(array_unique($names))) . '; calls on what it builds may not be followed.', $location);
            }
        }
    }

    /**
     * @param non-empty-list<string> $names
     *
     * @return string the names quoted, as `'audit'` or `'audit', 'tax' and 'ledger'`
     */
    private static function listed(array $names): string
    {
        $quoted = array_map(static fn(string $name): string => "'{$name}'", $names);
        $last = array_pop($quoted);

        return $quoted === [] ? $last : implode(', ', $quoted) . " and {$last}";
    }

    /**
     * @return array<string, string> the class, lowercase => what it stands for, when it is a
     *                               facade whose accessor the project declares
     */
    private function facadeOf(ClassInfo $class, ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): array
    {
        $owner = $this->facades->isFacade($class->name, $classes) ? $classes->declaringPart($class->name, Facades::ACCESSOR) : null;
        $accessor = $owner === null ? null : $this->source->method($project, $owner, Facades::ACCESSOR);
        $root = $accessor === null ? null : $this->facades->root($class->name, $classes->owningClass($class->name, $owner), $accessor);

        if ($accessor !== null && $root === null) {
            $diagnostics->notice("Cannot read what the facade {$class->name} stands for; its static calls are not followed.", $owner->methodLocation(Facades::ACCESSOR));
        }

        return $root === null ? [] : [strtolower($class->name) => $root];
    }
}
