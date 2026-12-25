<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Laravel\ComponentTemplate;
use Nexus\Laravel\ViewRender;

/**
 * A method of the project, the views it renders, and, for a `render()`, the strings it
 * returns, which a component's `render()` gives as the name of a view or as its Blade.
 */
final readonly class ViewRenderer
{
    /**
     * @param string $class the class, trait or enum that declares the method
     * @param list<ViewRender> $renders line by line
     * @param list<ComponentTemplate> $templates line by line
     */
    public function __construct(
        public string $class,
        public string $method,
        public array $renders,
        public array $templates = [],
    ) {}

    /**
     * @param list<non-empty-list<string>> $rendering the views from a changed view to each view
     *                                                whose rendering renders it, nearest first
     *
     * @return array{ViewRender, non-empty-list<string>}|null the render nearest the changed view,
     *                                                        one that names a view before one
     *                                                        that may render it, with the views
     *                                                        from the changed one to the
     *                                                        rendered one
     */
    public function nearest(array $rendering): ?array
    {
        foreach ($rendering as $chain) {
            $view = $chain[count($chain) - 1];
            $render = array_find($this->renders, static fn(ViewRender $render): bool => $render->names($view))
                ?? array_find($this->renders, static fn(ViewRender $render): bool => $render->renders($view));

            if ($render !== null) {
                return [$render, $chain];
            }
        }

        return null;
    }
}
