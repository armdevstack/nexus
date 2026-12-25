<?php

declare(strict_types=1);

namespace Nexus\Project;

use JsonException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Checks that a directory holds a Laravel project and reads what Nexus needs to know about it
 * from its composer.json and composer.lock.
 */
final readonly class ProjectLoader
{
    /**
     * Loads the Laravel project at the path: its real root, the PSR-4 directories of autoload
     * and autoload-dev, the Laravel version composer.lock records, if it can be read, and the
     * absolute path of the PHP that will run its artisan.
     *
     * @param string $phpBinary a path, or a command looked up in PATH
     *
     * @throws InvalidProject when the path is not the directory of a Laravel project,
     *                        composer.json cannot be read safely, or the PHP is not executable
     */
    public function load(string $path, string $phpBinary = PHP_BINARY): Project
    {
        $root = realpath($path);

        if ($root === false || ! is_dir($root)) {
            throw InvalidProject::notFound($path);
        }

        if (! is_file($root . '/artisan')) {
            throw InvalidProject::missingArtisan($root);
        }

        $composer = $this->readJson($root, 'composer.json') ?? throw InvalidProject::missingComposerJson($root);

        if (! $this->requiresLaravel($composer)) {
            throw InvalidProject::notLaravel($root);
        }

        return new Project(
            $root,
            $this->laravelVersion($root),
            $this->autoload($composer, 'autoload'),
            $this->autoload($composer, 'autoload-dev'),
            $this->executable($phpBinary),
        );
    }

    /**
     * An absolute path, because artisan runs from the project root rather than from here.
     *
     * @throws InvalidProject
     */
    private function executable(string $binary): string
    {
        $path = $this->absolutePath($binary);

        if ($path === null || ! is_file($path) || ! is_executable($path)) {
            throw InvalidProject::phpNotExecutable($binary);
        }

        return $path;
    }

    private function absolutePath(string $binary): ?string
    {
        if (! str_contains($binary, '/') && ! str_contains($binary, '\\')) {
            return new ExecutableFinder()->find($binary);
        }

        if (str_starts_with($binary, '/') || preg_match('~^[A-Za-z]:[\\\\/]~', $binary) === 1) {
            return $binary;
        }

        $workingDirectory = getcwd();

        return $workingDirectory === false ? null : $workingDirectory . DIRECTORY_SEPARATOR . $binary;
    }

    /**
     * @param array<mixed> $composer
     */
    private function requiresLaravel(array $composer): bool
    {
        $require = $composer['require'] ?? null;

        return is_array($require) && array_key_exists('laravel/framework', $require);
    }

    /**
     * The version is informative only, so an unreadable composer.lock leaves it unknown.
     */
    private function laravelVersion(string $root): ?string
    {
        try {
            $packages = $this->readJson($root, 'composer.lock')['packages'] ?? null;
        } catch (InvalidProject) {
            return null;
        }

        if (! is_array($packages)) {
            return null;
        }

        foreach ($packages as $package) {
            if (! is_array($package) || ($package['name'] ?? null) !== 'laravel/framework') {
                continue;
            }

            $version = $package['version'] ?? null;

            return is_string($version) ? ltrim($version, 'v') : null;
        }

        return null;
    }

    /**
     * @param array<mixed> $composer
     * @param string $section autoload or autoload-dev
     *
     * @return array<string, list<string>>
     */
    private function autoload(array $composer, string $section): array
    {
        $autoload = $composer[$section] ?? null;
        $psr4 = is_array($autoload) ? ($autoload['psr-4'] ?? null) : null;

        if (! is_array($psr4)) {
            return [];
        }

        $namespaces = [];

        foreach ($psr4 as $namespace => $directories) {
            $paths = array_values(array_filter((array) $directories, is_string(...)));
            $namespaces[(string) $namespace] = array_map($this->normalized(...), $paths);
        }

        ksort($namespaces, SORT_STRING);

        return $namespaces;
    }

    /**
     * @return string the path without `.` segments, empty segments and a `..` that a segment
     *                before it cancels, as git writes paths: `./app/` is `app`
     */
    private function normalized(string $path): string
    {
        $segments = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..' && $segments !== [] && end($segments) !== '..') {
                array_pop($segments);
            } elseif ($segment !== '' && $segment !== '.') {
                $segments[] = $segment;
            }
        }

        return (str_starts_with($path, '/') ? '/' : '') . implode('/', $segments);
    }

    /**
     * @param string $name a file in the root
     *
     * @return array<mixed>|null the decoded file; null when the project has no such file
     *
     * @throws InvalidProject when the file links outside the project, cannot be read or
     *                        decoded, or holds no JSON object
     */
    private function readJson(string $root, string $name): ?array
    {
        $file = "{$root}/{$name}";

        if (! is_file($file)) {
            return null;
        }

        $real = realpath($file);

        if ($real === false || ! str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
            throw InvalidProject::linkedOutside($name);
        }

        $contents = file_get_contents($file);

        if ($contents === false) {
            throw InvalidProject::unreadableJson($file, 'the file is not readable.');
        }

        try {
            $data = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidProject::unreadableJson($file, $exception->getMessage());
        }

        if (! is_array($data)) {
            throw InvalidProject::unreadableJson($file, 'it holds no JSON object.');
        }

        return $data;
    }
}
