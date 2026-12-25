<?php

declare(strict_types=1);

namespace Nexus\Project;

use Nexus\Diagnostics\DiagnosticScope;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * Lists the PHP files under directories of the project by the paths git knows them by, with
 * every symbolic link resolved, and reports what it cannot or will not read. The project's own
 * `vendor`, `node_modules` and `storage` directories are left out; a directory of that name
 * deeper in the project, such as `resources/views/vendor`, is read.
 */
final readonly class PhpFiles
{
    /**
     * The directories at the root of the project that hold no code of its own.
     */
    public const array EXCLUDED_DIRECTORIES = ['vendor', 'node_modules', 'storage'];

    /**
     * @param list<string> $directories absolute paths inside the project
     *
     * @return list<string> real paths, sorted, each once
     */
    public function in(Project $project, array $directories, DiagnosticScope $diagnostics): array
    {
        if ($directories === []) {
            return [];
        }

        $roots = array_values(array_filter(array_map(realpath(...), $directories), is_string(...)));
        $files = [];

        $finder = Finder::create()
            ->in($directories)
            ->filter(static fn(SplFileInfo $entry): bool => ! $entry->isDir() || ! in_array($project->relativePath($entry->getPathname()), self::EXCLUDED_DIRECTORIES, true), prune: true)
            ->ignoreUnreadableDirs();

        foreach ($finder as $entry) {
            $file = $this->file($project, $entry, $roots, $diagnostics);

            if ($file !== null) {
                $files[$file] = true;
            }
        }

        ksort($files, SORT_STRING);

        return array_keys($files);
    }

    /**
     * @param list<string> $roots the real paths of the directories listed
     *
     * @return string|null the real path of a PHP file to read
     */
    private function file(Project $project, SplFileInfo $entry, array $roots, DiagnosticScope $diagnostics): ?string
    {
        $path = $project->relativePath($entry->getPathname());
        $real = realpath($entry->getPathname());

        if ($entry->isDir()) {
            if ($entry->isLink() && ($real === false || ! $this->isUnder($real, $roots))) {
                $diagnostics->notice("{$path} links to a directory, which Nexus does not follow; the PHP files in it are not read.");
            } elseif (! $entry->isLink() && (! $entry->isReadable() || ! $entry->isExecutable())) {
                $diagnostics->notice("{$path} cannot be read; the PHP files in it are not read.");
            }

            return null;
        }

        if ($entry->getExtension() !== 'php') {
            return null;
        }

        if ($real === false || ! $project->contains($real)) {
            $diagnostics->notice("{$path} links to a file outside the project and is not read.");

            return null;
        }

        return $real;
    }

    /**
     * @param list<string> $roots
     */
    private function isUnder(string $path, array $roots): bool
    {
        return array_any($roots, static fn(string $root): bool => $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR));
    }
}
