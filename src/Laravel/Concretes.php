<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * What the service container builds for a binding, as Nexus reads it from the code that
 * registers it: the classes and the names it builds, and whether that is all of it.
 */
final readonly class Concretes
{
    /**
     * @param list<string> $classes the classes and the names the container builds or resolves
     *                              in turn
     * @param bool $isRead whether Nexus read everything the container may build
     */
    public function __construct(
        public array $classes = [],
        public bool $isRead = true,
    ) {}

    /**
     * Something Nexus cannot read, such as a variable or the value of another call.
     */
    public static function unread(): self
    {
        return new self(isRead: false);
    }
}
