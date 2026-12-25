<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Project\Project;

/**
 * Reads once what Laravel runs and fires for the events of the models of the project: the
 * observers of each model, and the event classes each model fires for its own events.
 */
final readonly class ModelEventsReader
{
    /**
     * @param Eloquent $eloquent tells which classes are models
     * @param ObserverRegistrations $observers finds the observers the project registers
     * @param ModelEventClasses $eventClasses finds the event classes a model fires
     */
    public function __construct(
        private Eloquent $eloquent,
        private ObserverRegistrations $observers,
        private ModelEventClasses $eventClasses,
    ) {}

    /**
     * Notes the observers and the event classes Nexus cannot read: their methods and their
     * listeners are not followed. A closure a model registers for one of its events, such as
     * `static::saved(function () { ... })`, is not followed either, and goes without a note,
     * as the README says.
     */
    public function read(ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): ModelEvents
    {
        $models = array_values(array_filter($classes->all(), fn(ClassInfo $class): bool => $this->eloquent->isModel($classes, $class)));
        $observers = [];
        $fired = [];

        foreach ($models as $model) {
            array_push($observers, ...$this->observers->attributed($classes, $model, $diagnostics));
            array_push($fired, ...$this->eventClasses->of($classes, $model, $project, $diagnostics));
        }

        foreach ($classes->all() as $class) {
            array_push($observers, ...$this->observers->registered($classes, $class, $project, $diagnostics));
        }

        return new ModelEvents(self::byModel($observers), $fired, array_map(static fn(ClassInfo $model): string => $model->name, $models));
    }

    /**
     * @param list<ModelObserver> $observers
     *
     * @return list<ModelObserver> by lowercase model, in the order found for each, each
     *                             observer of a model once
     */
    private static function byModel(array $observers): array
    {
        $byModel = [];

        foreach ($observers as $observer) {
            $byModel[strtolower($observer->model)][$observer->key()] ??= $observer;
        }

        ksort($byModel, SORT_STRING);

        return array_values(array_merge(...array_values($byModel)));
    }
}
