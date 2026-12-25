<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;
use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\UnionType;

/**
 * Finds the listeners Laravel discovers in directories, as `DiscoverEvents` does: in each
 * class declared in a file under one of them under the name Laravel guesses from the path of
 * the file, that it can build, its constructor public, and that does not opt out through
 * `ShouldBeDiscovered`, each public method whose name starts with `handle`, or is `__invoke`,
 * and that takes a parameter listens to every class the type of that parameter names. A
 * method the class takes from its traits or parents in the project counts too. Where the
 * project gives Laravel its own way to guess names, each class there counts.
 */
final readonly class DiscoveredListeners
{
    /**
     * What the name of a listening method starts with, in this case, as Laravel matches it.
     */
    private const string HANDLE = 'handle';

    private const string INVOKE = '__invoke';

    private const string CONSTRUCTOR = '__construct';

    /**
     * The interface through which a listener tells, lowercase, and its method.
     */
    private const string SHOULD_BE_DISCOVERED = 'illuminate\contracts\events\shouldbediscovered';

    private const string CHOOSES = 'shouldBeDiscovered';

    /**
     * The start of the guessed name that stands for the `app` directory, which Laravel turns
     * into the namespace of that directory, and the namespace it falls back on here.
     */
    private const string APP = 'App\\';

    /**
     * @param ClassSource $source reads the methods of the classes
     */
    public function __construct(
        private ClassSource $source,
    ) {}

    /**
     * Notes a class whose `shouldBeDiscovered()` it cannot read, and takes it as discovered.
     *
     * @param EventDiscovery $discovery the directories, each a pattern `glob()` expands, and
     *                                  whether the project sets how to guess class names
     *
     * @return list<EventListener>
     */
    public function in(EventDiscovery $discovery, ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): array
    {
        $roots = $this->expanded($discovery->directories, $project);
        $namespace = $project->appNamespace() ?? self::APP;
        $listeners = [];

        foreach ($roots === [] ? [] : $classes->all() as $class) {
            $isFound = self::isUnder($class, $roots) && self::isGuessed($class, $discovery, $namespace);

            if ($isFound && $this->isDiscovered($class, $classes, $project, $diagnostics)) {
                array_push($listeners, ...$this->listenersOf($class->name, $classes, $project));
            }
        }

        return $listeners;
    }

    /**
     * @param list<string> $roots the directories Laravel discovers in, relative to the project
     *                            root; `''` for the root itself
     */
    private static function isUnder(ClassInfo $class, array $roots): bool
    {
        return array_any($roots, static fn(string $root): bool => $root === '' || str_starts_with($class->location->file, "{$root}/"));
    }

    /**
     * Whether Laravel finds the class by the name it guesses for the file that declares it; any
     * class is taken as found when the project sets how to guess, which Nexus does not read.
     *
     * @param string $namespace the namespace of the `app` directory
     */
    private static function isGuessed(ClassInfo $class, EventDiscovery $discovery, string $namespace): bool
    {
        $guessed = self::guessedClass($class->location->file, $namespace);

        return $discovery->guessers !== [] || strtolower($guessed) === strtolower($class->name);
    }

    /**
     * @param string $file relative to the project root
     * @param string $namespace the namespace of the `app` directory
     *
     * @return string the class Laravel takes the file to declare, as
     *                `DiscoverEvents::classFromFile()` guesses it: the path without `.php`, its
     *                separators made those of namespaces and each `App\` the namespace of the
     *                `app` directory, then its words, which `-`, `_` and spaces part, joined,
     *                each from a capital letter
     */
    private static function guessedClass(string $file, string $namespace): string
    {
        $end = strrpos($file, '.php');
        $path = $end === false ? $file : substr_replace($file, '', $end, 4);
        $name = str_replace(['/', self::APP], ['\\', $namespace], ucfirst($path));
        $words = preg_split('/\s+/u', str_replace(['-', '_'], ' ', $name), -1, PREG_SPLIT_NO_EMPTY);

        return ucfirst(mb_lcfirst(implode('', array_map(mb_ucfirst(...), $words === false ? [] : $words))));
    }

    /**
     * Whether Laravel takes the class as it discovers: one it can build, which is concrete and
     * whose constructor is public, and whose `shouldBeDiscovered()` does not return `false`
     * when it implements `ShouldBeDiscovered`.
     */
    private function isDiscovered(ClassInfo $class, ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): bool
    {
        $chooses = in_array(self::SHOULD_BE_DISCOVERED, array_map(strtolower(...), $classes->implemented($class->name)), true);

        return $this->isBuilt($class, $classes, $project) && (! $chooses || $this->chooses($class, $classes, $project, $diagnostics));
    }

    /**
     * Whether the service container can build the class: it is concrete, and its constructor,
     * when it has one, is public.
     */
    private function isBuilt(ClassInfo $class, ClassIndex $classes, Project $project): bool
    {
        $constructor = $classes->composedMethod($class->name, self::CONSTRUCTOR);
        $declaration = $constructor === null ? null : $this->source->method($project, $constructor->part, $constructor->name);

        return ! $class->isAbstract && $declaration?->isPublic() !== false;
    }

    /**
     * What the `shouldBeDiscovered()` of the class returns; `true`, and noted, when Nexus cannot
     * read it, such as a value from config or a method outside the project.
     */
    private function chooses(ClassInfo $class, ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): bool
    {
        $method = $classes->composedMethod($class->name, self::CHOOSES);
        $declaration = $method === null ? null : $this->source->method($project, $method->part, $method->name);
        $chosen = $declaration === null ? null : Ast::bool(Ast::returnedAtEnd($declaration));

        if ($chosen === null) {
            $location = $method === null ? null : $method->part->methodLocation($method->name);
            $diagnostics->notice("Cannot read whether Laravel discovers {$class->name}, which its shouldBeDiscovered() tells; its listeners are followed.", $location ?? $class->location);
        }

        return $chosen ?? true;
    }

    /**
     * @param list<string> $directories
     *
     * @return list<string> the directories the patterns match below the project root, relative
     *                      to it: the root itself is the empty path
     */
    private function expanded(array $directories, Project $project): array
    {
        $found = [];

        foreach ($directories as $directory) {
            array_push($found, ...array_map($project->relativePath(...), $project->glob($directory, GLOB_ONLYDIR)));
        }

        return array_values(array_unique($found));
    }

    /**
     * @return list<EventListener> one for each listening method and each event it names
     */
    private function listenersOf(string $class, ClassIndex $classes, Project $project): array
    {
        $listeners = [];
        $seen = [];

        foreach ($classes->parts($class) as $part) {
            foreach (array_keys($part->methods) as $name) {
                $isListening = ! isset($seen[strtolower($name)]) && (str_starts_with($name, self::HANDLE) || $name === self::INVOKE);
                $seen[strtolower($name)] = true;
                array_push($listeners, ...$isListening ? $this->listenersIn($part, $name, $class, $project) : []);
            }
        }

        return $listeners;
    }

    /**
     * @param ClassInfo $part the part of the class that declares the method
     * @param string $class the listener, which `self` in a trait names
     *
     * @return list<EventListener>
     */
    private function listenersIn(ClassInfo $part, string $name, string $class, Project $project): array
    {
        $method = $this->source->method($project, $part, $name);
        $parameter = $method !== null && $method->isPublic() ? $method->params[0] ?? null : null;
        $location = $part->methodLocation($name) ?? new SourceLocation($part->location->file, $method?->getStartLine() ?? 1);
        $types = $parameter === null ? [] : $this->classNames($parameter->type);
        $events = array_filter(array_map(fn(string $type): ?string => $this->resolved($type, $part, $class), $types), static fn(?string $event): bool => $event !== null);

        return array_values(array_map(static fn(string $event): EventListener => new EventListener($event, $class, $name, $location), $events));
    }

    /**
     * @return string|null the class a type names, `self` and `parent` resolved as PHP does for
     *                     the part that declares the method; null for `parent` of a class
     *                     without one
     */
    private function resolved(string $type, ClassInfo $part, string $class): ?string
    {
        return match (strtolower($type)) {
            'self' => $part->isTrait ? $class : $part->name,
            'parent' => $part->parent,
            default => $type,
        };
    }

    /**
     * @return list<string> the classes a type names, as `Reflector::getParameterClassNames()`
     *                      reads them: a class, a nullable one, or the classes of a union; an
     *                      intersection names none
     */
    private function classNames(?Node $type): array
    {
        return match (true) {
            $type instanceof Name => [$type->toString()],
            $type instanceof NullableType => $this->classNames($type->type),
            $type instanceof UnionType => array_merge(...array_map(fn(Node $member): array => $member instanceof Name ? [$member->toString()] : [], $type->types)),
            default => [],
        };
    }
}
