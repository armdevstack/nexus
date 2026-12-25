<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * A listener the project registers for an event: a method of a class, or a closure.
 */
final readonly class EventListener
{
    private const string HANDLE = 'handle';

    /**
     * @param string|null $event the class or the name of the event; null for one Nexus cannot read
     * @param string|null $class the class of the listener; null for a closure, or for a
     *                           listener Nexus cannot read
     * @param string|null $method the method Laravel runs; null for `handle()`, or `__invoke()`
     *                            when the class has no `handle()`
     * @param bool $isClosure whether the listener is a closure, whose code Nexus does not follow
     */
    public function __construct(
        public ?string $event,
        public ?string $class,
        public ?string $method,
        public SourceLocation $location,
        public bool $isClosure = false,
    ) {}

    /**
     * @return string the method that handles the event, `handle()` unless one is named; the
     *                dispatcher runs `__invoke()` instead when the class has not that one
     */
    public function handler(): string
    {
        return $this->method ?? self::HANDLE;
    }

    /**
     * @return string what tells the listener from another: the event, the class and the
     *                method, as written, the closure, and where it is registered
     */
    public function key(): string
    {
        return implode('|', [$this->event ?? '?', $this->class ?? '?', $this->method ?? '', $this->isClosure ? 'closure' : '', $this->location]);
    }
}
