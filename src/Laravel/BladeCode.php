<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A piece of PHP a Blade view runs: the statements of a `@php` block, or the `echo` an echo
 * compiles to.
 */
final readonly class BladeCode
{
    /**
     * @param string $code PHP statements, without the opening tag
     * @param int $line the line of the view the code starts on
     */
    public function __construct(
        public string $code,
        public int $line,
    ) {}
}
