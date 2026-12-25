<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

/**
 * How the GitHub reports name a file of the project: from the directory Nexus runs in, which
 * GitHub Actions reads the file of an annotation from, the root of the repository in a
 * workflow.
 */
final readonly class GithubPaths
{
    /**
     * @param string $workingDirectory the directory Nexus runs in
     */
    public function __construct(
        private string $workingDirectory,
    ) {}

    /**
     * What goes before a path relative to the project root to name it from the working
     * directory: nothing when the project is that directory, the way down when it is inside
     * it, and the root itself otherwise.
     */
    public function prefix(string $root): string
    {
        $directory = realpath($this->workingDirectory);

        if ($directory === $root) {
            return '';
        }

        // The root of the file system is the one directory that already ends with a slash.
        $base = $directory === false ? null : rtrim($directory, '/') . '/';

        return $base !== null && str_starts_with($root, $base) ? substr($root, strlen($base)) . '/' : "{$root}/";
    }
}
