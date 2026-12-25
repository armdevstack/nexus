<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;

/**
 * What Laravel runs and fires for the events of the models of a project, as
 * {@see ModelEventsReader} reads it once per analysis: the observers of each model, and the
 * event classes each model fires for its own events.
 */
final readonly class ModelEvents
{
    /**
     * The events of a model, as Model::getObservableEvents() lists them: an observer may have a
     * method for each, and a model registers a closure for each through a static method of the
     * same name; those a model adds of its own through `$observables` are not read.
     */
    public const array EVENTS = [
        'retrieved', 'creating', 'created', 'updating', 'updated', 'saving', 'saved', 'restoring', 'restored',
        'replicating', 'trashed', 'deleting', 'deleted', 'forceDeleting', 'forceDeleted',
    ];

    /**
     * @param list<ModelObserver> $observers by lowercase model, each observer of a model once
     * @param list<ModelEventClass> $fired by lowercase model, in the order of each map
     * @param list<string> $models the models of the project, whose writes fire their events
     */
    public function __construct(
        public array $observers = [],
        public array $fired = [],
        public array $models = [],
    ) {}

    /**
     * The name Model::fireModelEvent() dispatches an event of the model under, which its
     * observers listen to, such as `eloquent.created: App\Models\Post`.
     */
    public static function name(string $event, string $model): string
    {
        return "eloquent.{$event}: {$model}";
    }

    /**
     * Whether a write of an object of the class fires the events of a model: the class is a
     * model of the project, or one the project registers observers for, such as a model of a
     * package.
     */
    public function firesEvents(string $class): bool
    {
        $isClass = static fn(string $model): bool => strcasecmp($model, $class) === 0;

        return array_any($this->models, $isClass) || array_any($this->observers, static fn(ModelObserver $observer): bool => $isClass($observer->model));
    }

    /**
     * The static methods Laravel runs as it first boots a model, where the model registers
     * closures for its events: `booting()`, `boot()`, the boot method of each trait the model
     * and its parents use, named after the trait, such as `bootHasSlug()` for HasSlug, and
     * `booted()`. A method marked with `#[Boot]` is not read.
     *
     * @return list<string> those the model has, each once, in the order Laravel runs them
     */
    public static function bootMethods(string $model, ClassIndex $classes): array
    {
        $traits = array_merge(...array_map(static fn(ClassInfo $part): array => $part->traits, $classes->parts($model)));
        $traitMethods = array_map(static fn(string $trait): string => 'boot' . basename(str_replace('\\', '/', $trait)), $traits);

        return $classes->availableMethods($model, array_values(array_unique(['booting', 'boot', ...$traitMethods, 'booted'])));
    }

    /**
     * @return string|null the class the model fires for its event, as its `$dispatchesEvents`
     *                     maps it; null when it maps none
     */
    public function eventClass(string $model, string $event): ?string
    {
        return array_find($this->fired, static fn(ModelEventClass $fired): bool => strcasecmp($fired->model, $model) === 0 && $fired->event === $event)?->class;
    }

    /**
     * @return list<EventListener> the observers, as Laravel registers each: a listener of the
     *                             events of its model
     */
    public function listeners(): array
    {
        return array_merge(...array_map(static fn(ModelObserver $observer): array => $observer->listeners(), $this->observers));
    }
}
