<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A directive of a Blade view with the arguments it is given, `@include('posts.card')`.
 */
final readonly class BladeDirective
{
    /**
     * @param string $name lowercase, without the `@`
     * @param string|null $arguments with their parentheses; null for arguments whose
     *                               parentheses never balance
     * @param int $line the line of the arguments
     */
    public function __construct(
        public string $name,
        public ?string $arguments,
        public int $line,
    ) {}
}
