<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * An event class a model fires for one of its own events, as its `$dispatchesEvents` maps
 * them: Laravel creates the class with the model and dispatches it, which runs its listeners.
 */
final readonly class ModelEventClass
{
    /**
     * @param string $model the model, fully qualified
     * @param string $event the event of the model, such as `created`
     * @param string $class the event class, fully qualified
     * @param SourceLocation $location the entry of `$dispatchesEvents` that maps it
     */
    public function __construct(
        public string $model,
        public string $event,
        public string $class,
        public SourceLocation $location,
    ) {}
}
