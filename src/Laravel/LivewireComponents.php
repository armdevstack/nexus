<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;

/**
 * Mirrors how Livewire finds a component by its name: each dot-separated part in studly case
 * under `Livewire` of the app namespace, or under `Http\Livewire` as Livewire 2 has it, or the
 * `Index` class there; and the view a component without `render()` shows.
 */
final readonly class LivewireComponents
{
    /**
     * The namespaces of the components under the app namespace, the current one first.
     */
    private const array NAMESPACES = ['Livewire\\', 'Http\Livewire\\'];

    /**
     * Where a component without `render()` finds its view.
     */
    private const string VIEW_DIRECTORY = 'livewire.';

    /**
     * @param Naming $naming turns each part of a component name into its part of a class name
     */
    public function __construct(
        private Naming $naming,
    ) {}

    /**
     * @param string $name such as `posts.create-form`
     * @param string|null $appNamespace the namespace of the app directory, such as `App\`
     *
     * @return string|null the component class as the project declares it, such as
     *                     `App\Livewire\Posts\CreateForm`; null for one Nexus cannot find in
     *                     the project
     */
    public function classOf(string $name, ?string $appNamespace, ClassIndex $classes): ?string
    {
        if ($appNamespace === null) {
            return null;
        }

        $class = implode('\\', array_map($this->naming->studly(...), explode('.', $name)));

        foreach (self::NAMESPACES as $namespace) {
            $found = $classes->find("{$appNamespace}{$namespace}{$class}") ?? $classes->find("{$appNamespace}{$namespace}{$class}\\Index");

            if ($found !== null) {
                return $found->name;
            }
        }

        return null;
    }

    /**
     * The view of a component whose class has no `render()`: `livewire.posts.create-form` for
     * `posts.create-form`.
     */
    public function defaultView(string $name): string
    {
        return self::VIEW_DIRECTORY . $name;
    }
}
