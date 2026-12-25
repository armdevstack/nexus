<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Laravel\ViewRender;

/**
 * What a Blade renders in turn: the views, and the component classes whose code Laravel runs
 * as it renders their tags.
 */
final readonly class BladeRendering
{
    /**
     * @param list<ViewRender> $views line by line
     * @param list<string> $components the component classes, as the project declares them
     */
    public function __construct(
        public array $views = [],
        public array $components = [],
    ) {}

    /**
     * What this Blade and the others render together, each component class once.
     */
    public function with(self ...$others): self
    {
        $all = [$this, ...$others];

        return new self(
            array_merge(...array_map(static fn(self $rendering): array => $rendering->views, $all)),
            array_values(array_unique(array_merge(...array_map(static fn(self $rendering): array => $rendering->components, $all)))),
        );
    }
}
