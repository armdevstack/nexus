<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * What a component stands for: a component class, which shows what its `render()` renders,
 * or a view.
 */
final readonly class ComponentDefinition
{
    /**
     * @param string|null $class the component class, as the project declares it
     * @param string|null $view the view, for a component without a class
     */
    private function __construct(
        public ?string $class,
        public ?string $view,
    ) {}

    /**
     * A component class of the project.
     */
    public static function ofClass(string $class): self
    {
        return new self($class, null);
    }

    /**
     * A view, such as an anonymous Blade component.
     */
    public static function ofView(string $view): self
    {
        return new self(null, $view);
    }
}
