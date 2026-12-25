<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Mirrors how Laravel names a view: `posts.index` for `resources/views/posts/index.blade.php`,
 * or `pagination::simple` in a namespace.
 */
final readonly class ViewNames
{
    /**
     * Separates the namespace of a view from its name, as in `mail::button`.
     */
    public const string NAMESPACE_DELIMITER = '::';

    /**
     * Where Laravel keeps the views of the project, relative to its root.
     */
    public const string DIRECTORY = 'resources/views';

    /**
     * The extensions of the views Blade and PHP render, the longest first.
     */
    private const array EXTENSIONS = ['.blade.php', '.php'];

    /**
     * Where the project overrides the views of a namespace, as a package's `loadViewsFrom()`
     * looks there first.
     */
    private const string OVERRIDES = '#^vendor/([^/]+)/(.+)$#';

    /**
     * The directories of mail components, which a markdown mail looks up for `mail::button`:
     * `html/button` as html, `text/button` as text.
     */
    private const string MAIL_COMPONENTS = '#^(?:html|text)/(.+)$#';

    /**
     * @param string $path relative to the project root
     *
     * @return string|null the name Laravel renders the view file by, a view in
     *                     `resources/views/vendor/pagination` in the `pagination` namespace;
     *                     null for any other file
     */
    public function ofPath(string $path): ?string
    {
        $extension = array_find(self::EXTENSIONS, static fn(string $extension): bool => str_ends_with($path, $extension));

        if (! str_starts_with($path, self::DIRECTORY . '/') || $extension === null) {
            return null;
        }

        $view = substr($path, strlen(self::DIRECTORY . '/'), -strlen($extension));

        if (preg_match(self::OVERRIDES, $view, $override) !== 1) {
            return str_replace('/', '.', $view);
        }

        [, $namespace, $name] = $override;
        $name = $namespace === 'mail' && preg_match(self::MAIL_COMPONENTS, $name, $component) === 1 ? $component[1] : $name;

        return $namespace . self::NAMESPACE_DELIMITER . str_replace('/', '.', $name);
    }

    /**
     * @param string $directory relative to the project root
     *
     * @return string|null what the names of the views in the directory start with: `blade.` for
     *                     `resources/views/blade`, nothing for `resources/views` itself; null
     *                     for a directory outside the views of the project
     */
    public function ofDirectory(string $directory): ?string
    {
        $directory = rtrim($directory, '/') . '/';

        return str_starts_with($directory, self::DIRECTORY . '/')
            ? str_replace('/', '.', substr($directory, strlen(self::DIRECTORY . '/')))
            : null;
    }

    /**
     * The name Laravel looks the view up by, as `Illuminate\View\ViewName::normalize()` makes
     * it: `posts/index` is `posts.index`; the namespace is kept as written.
     */
    public function normalize(string $name): string
    {
        $namespaceEnd = strpos($name, self::NAMESPACE_DELIMITER);

        if ($namespaceEnd === false) {
            return str_replace('/', '.', $name);
        }

        $view = substr($name, $namespaceEnd + strlen(self::NAMESPACE_DELIMITER));

        return substr($name, 0, $namespaceEnd) . self::NAMESPACE_DELIMITER . str_replace('/', '.', $view);
    }
}
