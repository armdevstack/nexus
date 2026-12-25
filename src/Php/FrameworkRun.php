<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * A method the framework runs for an object handed to it, which no call in the code shows, or
 * the closures such a method hands it to keep, which it runs instead of the method.
 */
final readonly class FrameworkRun
{
    /**
     * @param string $method the method as PHP looks it up in the class
     * @param string|null $kept the name the method hands the framework the closures it runs
     *                          under, as {@see KeptClosures} tells it, such as the event
     *                          `saving` of a model's `booted()`; null when it runs the method
     */
    public function __construct(
        public string $class,
        public string $method,
        public ?string $kept = null,
    ) {}

    /**
     * @return string the class and the method, lowercase, as PHP compares them, with the name
     *                of the closures run instead of it
     */
    public function key(): string
    {
        return strtolower("{$this->class}::{$this->method}") . ($this->kept === null ? '' : " {$this->kept}");
    }
}
