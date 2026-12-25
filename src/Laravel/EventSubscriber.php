<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * A subscriber the project registers, in `$subscribe` or with `subscribe()` on the event
 * dispatcher: a class whose `subscribe()` maps its listeners to events.
 */
final readonly class EventSubscriber
{
    /**
     * @param string|null $class null for one Nexus cannot read
     * @param SourceLocation $location where it is registered
     */
    public function __construct(
        public ?string $class,
        public SourceLocation $location,
    ) {}
}
