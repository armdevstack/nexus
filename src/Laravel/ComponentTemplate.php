<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A string a component's `render()` returns: the name of a view, or the Blade to render.
 */
final readonly class ComponentTemplate
{
    /**
     * @param string $text the string as PHP gives it
     * @param int $line the line its text starts on
     */
    public function __construct(
        public string $text,
        public int $line,
    ) {}
}
