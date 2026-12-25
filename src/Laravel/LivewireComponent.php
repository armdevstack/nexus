<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A Livewire component a view embeds, with `<livewire:counter />` or `@livewire('counter')`.
 */
final readonly class LivewireComponent
{
    /**
     * @param string $name the component's name, such as `posts.create-form`
     * @param int $line the line that embeds it
     */
    public function __construct(
        public string $name,
        public int $line,
    ) {}
}
