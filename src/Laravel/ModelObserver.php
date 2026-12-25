<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * An observer of a model: a class whose methods named after the events of the model, such as
 * `created()`, Laravel runs when the model fires those events.
 */
final readonly class ModelObserver
{
    /**
     * @param string $model the model, fully qualified
     * @param string $observer the observer, fully qualified
     * @param SourceLocation $location where the project registers it: the `#[ObservedBy]` or
     *                                 the call of `observe()`
     * @param list<string> $events the events of the model the observer has a method for, each
     *                             named after its method
     */
    public function __construct(
        public string $model,
        public string $observer,
        public SourceLocation $location,
        public array $events,
    ) {}

    /**
     * @return string the model and the observer, lowercase, as PHP compares class names: the
     *                same for an observer registered twice for the model
     */
    public function key(): string
    {
        return strtolower("{$this->model} {$this->observer}");
    }

    /**
     * The listeners Laravel registers for the observer, as Model::registerObserver() does: on
     * the name of each event of the model the observer has a method for, that method.
     *
     * @return list<EventListener>
     */
    public function listeners(): array
    {
        return array_map(fn(string $event): EventListener => new EventListener(ModelEvents::name($event, $this->model), $this->observer, $event, $this->location), $this->events);
    }
}
