<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * An object code hands the framework, and how it hands it over.
 */
final readonly class Handover
{
    /**
     * @param string $object the object, as a call site names its target: a class for an object
     *                       created with `new` or by a static call of the class itself, or a
     *                       variable as `$name`
     */
    public function __construct(
        public string $object,
        public HandoverKind $kind,
    ) {}

    /**
     * @return string how the object is handed over, then the object, which tells two
     *                handovers apart
     */
    public function key(): string
    {
        return "{$this->kind->value} {$this->object}";
    }
}
