<?php

declare(strict_types=1);

namespace Nexus\Project;

/**
 * The Laravel application being analyzed: its root, what composer.json and composer.lock say
 * about it, and the PHP that runs its artisan.
 */
final readonly class Project
{
    /**
     * The directory inside the project where Nexus keeps what it writes there.
     */
    public const string NEXUS_DIRECTORY = '.nexus';

    /**
     * @param array<string, list<string>> $autoload PSR-4 namespace prefix => directories relative to the root
     * @param array<string, list<string>> $devAutoload the same for autoload-dev, which holds the tests
     * @param string $phpBinary the PHP that runs the project's artisan, which may differ from the one running Nexus
     */
    public function __construct(
        public string $root,
        public ?string $laravelVersion,
        public array $autoload,
        public array $devAutoload = [],
        public string $phpBinary = PHP_BINARY,
    ) {}

    /**
     * @return list<string> the directories that hold the tests, relative to the root: `tests`, where
     *                      Laravel and Pest keep them, and those of autoload-dev, without a
     *                      trailing slash
     */
    public function testDirectories(): array
    {
        $directories = array_map(static fn(string $directory): string => trim($directory, '/'), ['tests', ...array_merge(...array_values($this->devAutoload))]);

        return array_values(array_unique(array_filter($directories, static fn(string $directory): bool => $directory !== '' && $directory !== '.')));
    }

    /**
     * @return string|null the namespace of the `app` directory, as `Application::getNamespace()`
     *                     reads it from the PSR-4 autoload, such as `App\`; null when no prefix
     *                     maps to it
     */
    public function appNamespace(): ?string
    {
        foreach ($this->autoload as $namespace => $directories) {
            if (array_any($directories, static fn(string $directory): bool => in_array(trim($directory, '/'), ['app', './app'], true))) {
                return $namespace;
            }
        }

        return null;
    }

    /**
     * The absolute path of a path relative to the root; the root itself when none is given.
     *
     * @param string $relative relative to the root; a leading `/` is ignored
     */
    public function path(string $relative = ''): string
    {
        if ($relative === '') {
            return $this->root;
        }

        return $this->root . '/' . ltrim($relative, '/');
    }

    /**
     * The absolute path of a file or directory inside `.nexus`, the one directory Nexus writes
     * in the project.
     *
     * @param string $relative relative to `.nexus`, such as `index.sqlite`
     *
     * @throws InvalidProject when `.nexus` is a symbolic link, which a checked-out project could
     *                        point anywhere on the disk
     */
    public function nexusPath(string $relative): string
    {
        $directory = $this->path(self::NEXUS_DIRECTORY);

        if (is_link($directory)) {
            throw InvalidProject::linkedNexusDirectory(self::NEXUS_DIRECTORY);
        }

        return "{$directory}/{$relative}";
    }

    /**
     * Whether the path, with every symbolic link resolved, is inside the project.
     */
    public function contains(string $path): bool
    {
        $real = realpath($path);

        return $real !== false && ($real === $this->root || str_starts_with($real, $this->root . DIRECTORY_SEPARATOR));
    }

    /**
     * @param string $relative a path relative to the root
     *
     * @return string|null the content of the file; null when it is missing or unreadable, or
     *                     lies outside the project once every symbolic link is resolved
     */
    public function read(string $relative): ?string
    {
        $file = $this->path($relative);

        if (! is_file($file) || ! is_readable($file) || ! $this->contains($file)) {
            return null;
        }

        $content = file_get_contents($file);

        return $content === false ? null : $content;
    }

    /**
     * @param string $pattern a pattern `glob()` expands, relative to the root; empty for the
     *                        root itself
     * @param int $flags the flags of `glob()`, such as `GLOB_ONLYDIR`
     *
     * @return list<string> the absolute paths the pattern matches below the root, sorted: the
     *                      root is matched as written, whatever characters its path has, and
     *                      a pattern that climbs out of it (`../*`) matches nothing there.
     *                      Symbolic links are not resolved here.
     */
    public function glob(string $pattern, int $flags = 0): array
    {
        $root = DIRECTORY_SEPARATOR === '/' ? preg_replace('/[\\\\*?\[\]]/', '\\\\$0', $this->root) ?? $this->root : $this->root;
        $matches = glob($pattern === '' ? $root : $root . '/' . ltrim($pattern, '/'), $flags);

        return array_values(array_filter($matches === false ? [] : $matches, $this->isBelowRoot(...)));
    }

    /**
     * The path as nodes and diagnostics store it, relative to the root, which is the empty
     * path; a path outside the root comes back unchanged. Symbolic links are not resolved here.
     */
    public function relativePath(string $absolute): string
    {
        if ($absolute === $this->root) {
            return '';
        }

        $prefix = $this->root . '/';

        if (! str_starts_with($absolute, $prefix)) {
            return $absolute;
        }

        return substr($absolute, strlen($prefix));
    }

    /**
     * Whether the path, as written, is the root or a path inside it that never climbs out
     * through `..`.
     */
    private function isBelowRoot(string $path): bool
    {
        $relative = $this->relativePath($path);

        return $relative === '' || ($relative !== $path && preg_match('#(?:^|/)\.\.(?:/|$)#', $relative) !== 1);
    }
}
