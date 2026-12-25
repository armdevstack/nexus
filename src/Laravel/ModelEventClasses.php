<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\KnownValues;
use Nexus\Project\Project;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Stmt\ClassLike;

/**
 * Reads the event classes a model fires for its own events, as its `$dispatchesEvents` maps
 * them: Model::fireCustomModelEvent() creates the class mapped to the event with the model and
 * dispatches it.
 */
final readonly class ModelEventClasses
{
    private const string PROPERTY = 'dispatchesEvents';

    /**
     * @param ClassSource $source reads the declaration that gives the property its map
     */
    public function __construct(
        private ClassSource $source,
    ) {}

    /**
     * The event classes the model fires, as the nearest `$dispatchesEvents` of its lineage
     * maps them: its own, that of a trait it uses, or a parent's; Model's own maps none. Notes
     * a map, or an event class of it, that Nexus cannot read.
     *
     * @return list<ModelEventClass> in the order of the map
     */
    public function of(ClassIndex $classes, ClassInfo $model, Project $project, DiagnosticScope $diagnostics): array
    {
        $part = array_find($classes->parts($model->name), static fn(ClassInfo $part): bool => $part->property(self::PROPERTY) !== null);
        $declaration = $part === null ? null : $this->source->declaration($project, $part);

        if ($part === null || $declaration === null) {
            return [];
        }

        return self::mapped($declaration, $part, $model->name, $classes->owningClass($model->name, $part)->name, $diagnostics);
    }

    /**
     * @param ClassInfo $part the class or the trait that declares the property
     * @param string $owner the class whose map it is, which the notes name
     *
     * @return list<ModelEventClass>
     */
    private static function mapped(ClassLike $declaration, ClassInfo $part, string $model, string $owner, DiagnosticScope $diagnostics): array
    {
        $values = KnownValues::in($declaration);
        $map = $values->resolve(Ast::propertyDefault($declaration, self::PROPERTY));

        // A property declared without a value maps no event.
        if ($map === null || Ast::isNull($map)) {
            return [];
        }

        if (! $map instanceof Array_) {
            self::noteMap($owner, new SourceLocation($part->location->file, $part->property(self::PROPERTY)->line ?? $part->location->line), $diagnostics);

            return [];
        }

        $fired = array_map(static fn(ArrayItem $item): ?ModelEventClass => self::entry($item, $values, $model, $owner, $part->location->file, $diagnostics), $map->items);

        return array_values(array_filter($fired, static fn(?ModelEventClass $entry): bool => $entry !== null));
    }

    /**
     * @param string $owner the class whose map it is, which the notes name
     *
     * @return ModelEventClass|null null for an entry Nexus cannot read, which is noted
     */
    private static function entry(ArrayItem $item, KnownValues $values, string $model, string $owner, string $file, DiagnosticScope $diagnostics): ?ModelEventClass
    {
        $location = new SourceLocation($file, $item->getStartLine());
        $event = $item->key === null || $item->unpack ? null : $values->string($item->key);
        $class = $values->string($item->value);

        if ($event === null) {
            self::noteMap($owner, $location, $diagnostics);

            return null;
        }

        if ($class === null) {
            $diagnostics->notice("Cannot read the event class {$owner} fires for its {$event} event; its listeners are not followed.", $location);

            return null;
        }

        return new ModelEventClass($model, $event, ltrim($class, '\\'), $location);
    }

    private static function noteMap(string $owner, SourceLocation $location, DiagnosticScope $diagnostics): void
    {
        $diagnostics->notice("Cannot read the event classes {$owner} fires for its events; their listeners are not followed.", $location);
    }
}
