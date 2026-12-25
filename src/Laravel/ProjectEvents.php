<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The listeners of the events of a project, as {@see ProjectEventsReader} reads them once per
 * analysis: those the project registers and those Laravel discovers in it, and the observers of
 * its models, which listen to the events of a model.
 */
final readonly class ProjectEvents
{
    /**
     * @param list<EventListener> $listeners those the project registers and those Laravel
     *                                       discovers, closures and listeners Nexus cannot read
     *                                       included; the observers are not among them
     * @param ModelEvents $models the observers of the models, and the event classes the models
     *                            fire for their own events
     */
    public function __construct(
        public array $listeners = [],
        public ModelEvents $models = new ModelEvents(),
    ) {}

    /**
     * @return list<EventListener> the listeners the project registers and those Laravel
     *                             discovers, then those Laravel registers for the observers of
     *                             the models, on the events of each model
     */
    public function allListeners(): array
    {
        return [...$this->listeners, ...$this->models->listeners()];
    }
}
