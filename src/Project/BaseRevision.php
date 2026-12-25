<?php

declare(strict_types=1);

namespace Nexus\Project;

use Closure;

/**
 * Lends the files of the project at the commit a base revision names: the merge base of the
 * revision and HEAD, the commit `impact --base` compares from. Git reads them from its
 * objects, so neither the repository nor the work tree changes; they are written into
 * `.nexus/base` and removed once used, with `.nexus` itself where they made it, so one run
 * at a time can borrow them. Only what an
 * analysis of the source reads is written: the PHP files outside the project's own `vendor`,
 * `node_modules` and `storage`, and the files at the root that tell the project.
 */
final readonly class BaseRevision
{
    /**
     * The directory in `.nexus` the files are written in.
     */
    public const string DIRECTORY = 'base';

    /**
     * The files at the root that are not PHP and that an analysis reads: `artisan` and
     * composer.json tell a Laravel project, composer.lock its version, and `.env.example`
     * the driver of its database.
     */
    private const array ROOT_FILES = ['artisan', 'composer.json', 'composer.lock', '.env.example'];

    /**
     * @param Git $git reads the files from the repository
     * @param Directories $directories writes them and removes them
     */
    public function __construct(
        private Git $git,
        private Directories $directories,
    ) {}

    /**
     * Writes the files of the project at the base revision, hands their directory to the
     * closure, and removes them when it returns or throws.
     *
     * @template T
     *
     * @param Closure(string, string): T $use takes the directory, the root of the project as
     *                                    it was, and the commit the files are of
     *
     * @return T what the closure returns
     *
     * @throws GitFailed when git cannot tell the merge base or read the files
     * @throws DirectoryFailed when the files cannot be written or removed
     * @throws InvalidProject when `.nexus` is a symbolic link
     */
    public function with(Project $project, string $base, Closure $use): mixed
    {
        $directory = $project->nexusPath(self::DIRECTORY);
        $nexus = dirname($directory);
        $made = ! is_dir($nexus);
        $commit = $this->git->mergeBase($project, $base);
        $files = $this->git->files($project, $commit, self::analyzed(...));
        $this->directories->remove($directory);

        try {
            $this->write($directory, $files);

            return $use($directory, $commit);
        } finally {
            $this->directories->remove($directory);

            if ($made) {
                $this->directories->removeIfEmpty($nexus);
            }
        }
    }

    /**
     * @param string $path relative to the project
     */
    private static function analyzed(string $path): bool
    {
        if (in_array($path, self::ROOT_FILES, true)) {
            return true;
        }

        return str_ends_with($path, '.php') && ! in_array(explode('/', $path)[0], PhpFiles::EXCLUDED_DIRECTORIES, true);
    }

    /**
     * @param array<string, string> $files the content of each file by its path relative to
     *                                     the directory
     *
     * @throws DirectoryFailed
     */
    private function write(string $directory, array $files): void
    {
        $this->directories->create($directory);

        foreach ($files as $path => $content) {
            $this->directories->create(dirname("{$directory}/{$path}"));
            $this->directories->write("{$directory}/{$path}", $content);
        }
    }
}
