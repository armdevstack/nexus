<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * A Blade component a view uses, by its tag, as `<x-alert>` uses `alert`, or by its class, as
 * `@component(Alert::class)` does.
 */
final readonly class BladeComponent
{
    /**
     * @param string $name the name in the tag, such as `forms.input` or `mail::button`, or the
     *                     class
     * @param int $line the line of the tag or the directive
     * @param bool $isClass whether the view names the class of the component
     */
    public function __construct(
        public string $name,
        public int $line,
        public bool $isClass = false,
    ) {}

    /**
     * How the view writes the component: `<x-alert>`, or `@component(App\View\Components\Alert)`.
     */
    public function written(): string
    {
        return $this->isClass ? "@component({$this->name})" : "<x-{$this->name}>";
    }
}
