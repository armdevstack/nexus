<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A method the PHP of a Blade view calls: on an object, known by the name of the method alone,
 * since the view does not say the class of the object, or on a class the view names in full.
 */
final readonly class BladeCall
{
    /**
     * @param string|null $class the class a static call names in full, without the leading
     *                           backslash; null for a call on an object
     * @param string $method the method, as written
     */
    public function __construct(
        public ?string $class,
        public string $method,
    ) {}

    /**
     * The call without regard to case, as PHP finds a method: `class::method` for a static
     * call, the method alone for a call on an object.
     */
    public function key(): string
    {
        return strtolower($this->class === null ? $this->method : "{$this->class}::{$this->method}");
    }
}
