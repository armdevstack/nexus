<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Mirrors how Blade finds what a component stands for, as
 * `ComponentTagCompiler::componentClass()` does for a tag: a class of the project under
 * `View\Components` of the app namespace, else an anonymous component view under
 * `components`, else one in a directory `Blade::anonymousComponentPath()` registers, else, for
 * a mail component, the mail view of that name. A component named by its class is that class.
 */
final readonly class BladeComponents
{
    private const string CLASS_NAMESPACE = 'View\Components\\';

    private const string ANONYMOUS_DIRECTORY = 'components.';

    /**
     * The namespace of the mail components, which a markdown mail renders as views.
     */
    private const string MAIL_NAMESPACE = 'mail' . ViewNames::NAMESPACE_DELIMITER;

    /**
     * @param Naming $naming turns each part of a component name into its part of a class name
     * @param ViewNames $names names the views of a registered directory
     */
    public function __construct(
        private Naming $naming,
        private ViewNames $names,
    ) {}

    /**
     * @return ComponentDefinition|null null for a component Nexus cannot find in the project,
     *                                  such as one a package registers
     */
    public function definition(BladeComponent $used, BladeComponentScope $scope): ?ComponentDefinition
    {
        $component = $used->name;

        if ($used->isClass) {
            $class = $scope->classes->find(ltrim($component, '\\'));

            return $class === null ? null : ComponentDefinition::ofClass($class->name);
        }

        foreach ($this->classes($component, $scope->appNamespace) as $name) {
            $class = $scope->classes->find($name);

            if ($class !== null) {
                return ComponentDefinition::ofClass($class->name);
            }
        }

        $view = array_find(
            [...$this->anonymousViews($component), ...$this->registeredViews($component, $scope->paths)],
            static fn(string $view): bool => isset($scope->views[$view]),
        );

        return match (true) {
            $view !== null => ComponentDefinition::ofView($view),
            str_starts_with($component, self::MAIL_NAMESPACE) => ComponentDefinition::ofView($component),
            default => null,
        };
    }

    /**
     * @return list<string> the classes Blade tries, as `guessClassName()` names them:
     *                      `App\View\Components\Forms\Input` for `forms.input`, then
     *                      `App\View\Components\Forms\Input\Input`
     */
    private function classes(string $component, ?string $appNamespace): array
    {
        if ($appNamespace === null || str_contains($component, ViewNames::NAMESPACE_DELIMITER)) {
            return [];
        }

        $class = $appNamespace . self::CLASS_NAMESPACE . implode('\\', array_map($this->naming->studly(...), explode('.', $component)));

        return [$class, $class . '\\' . $this->afterLast($class, '\\')];
    }

    /**
     * @return list<string> the views Blade tries for an anonymous component, as
     *                      `guessAnonymousComponentUsingNamespaces()` names them:
     *                      `components.forms.input`, then its `index`, then the view named as its
     *                      last part; in a namespace, `components` follows the namespace
     */
    private function anonymousViews(string $component): array
    {
        $delimiter = strpos($component, ViewNames::NAMESPACE_DELIMITER);
        $view = $delimiter === false
            ? self::ANONYMOUS_DIRECTORY . $component
            : substr_replace($component, ViewNames::NAMESPACE_DELIMITER . self::ANONYMOUS_DIRECTORY, $delimiter, strlen(ViewNames::NAMESPACE_DELIMITER));
        $lastSegment = $this->afterLast($this->afterLast($component, '.'), ':');

        return [$view, "{$view}.index", "{$view}.{$lastSegment}"];
    }

    /**
     * @param list<AnonymousComponentPath> $paths
     *
     * @return list<string> the views Blade tries in each registered directory, as
     *                      `guessAnonymousComponentUsingPaths()` names them: `blade.forms.input`
     *                      for `forms.input` in `resources/views/blade`, then its `index`, then
     *                      the view named as its last part; a directory with a prefix serves
     *                      names in that namespace too, without it
     */
    private function registeredViews(string $component, array $paths): array
    {
        $views = [];

        foreach ($paths as $path) {
            $directory = $path->directory === null ? null : $this->names->ofDirectory($path->directory);
            $name = $this->nameIn($component, $path->prefix);

            if ($directory !== null && $name !== null) {
                array_push($views, $directory . $name, "{$directory}{$name}.index", "{$directory}{$name}." . $this->afterLast($name, '.'));
            }
        }

        return $views;
    }

    /**
     * @return string|null the name of the component within a directory registered with the
     *                     prefix; null for a component of another namespace
     */
    private function nameIn(string $component, ?string $prefix): ?string
    {
        $namespace = $prefix . ViewNames::NAMESPACE_DELIMITER;

        return match (true) {
            str_starts_with($component, $namespace) => substr($component, strlen($namespace)),
            str_contains($component, ViewNames::NAMESPACE_DELIMITER) => null,
            default => $component,
        };
    }

    /**
     * @return string what follows the last occurrence of the search, as `Str::afterLast()`
     *                gives it: all of the subject when the search is not in it
     */
    private function afterLast(string $subject, string $search): string
    {
        $position = strrpos($subject, $search);

        return $position === false ? $subject : substr($subject, $position + strlen($search));
    }
}
