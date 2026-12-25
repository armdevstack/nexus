<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * What a Blade view refers to: the views it renders, the components it uses and the Livewire
 * components it embeds.
 */
final readonly class BladeView
{
    /**
     * @param list<ViewRender> $views the views its directives render, such as `@extends` and
     *                                `@include`, line by line; a name built at runtime, and a
     *                                component chosen at runtime, render any view
     * @param list<BladeComponent> $components the components its tags and `@component` use,
     *                                          line by line
     * @param list<LivewireComponent> $livewire the Livewire components it embeds, line by line
     * @param list<int> $unread the lines of directives whose arguments, and of `@php` blocks
     *                          and echoes whose PHP, may name a view and Nexus cannot read,
     *                          in order
     */
    public function __construct(
        public array $views = [],
        public array $components = [],
        public array $livewire = [],
        public array $unread = [],
    ) {}
}
