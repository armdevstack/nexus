<?php

declare(strict_types=1);

namespace Nexus\Discovery\Listener;

/**
 * A class the service container builds for a listener, with the methods Laravel runs on it
 * that the class has.
 */
final readonly class BuiltListener
{
    /**
     * @param string $class as the project declares it
     * @param non-empty-list<string> $methods the one that handles the event first
     */
    public function __construct(
        public string $class,
        public array $methods,
    ) {}

    /**
     * @return string the class and the method that handles the event, lowercase, as one node
     *                of the graph stands for them
     */
    public function key(): string
    {
        return strtolower("{$this->class}@{$this->methods[0]}");
    }
}
