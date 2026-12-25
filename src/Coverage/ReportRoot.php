<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Nexus\Project\Project;

/**
 * Where the report's source directory is in the project. A report written on a CI runner
 * names the runner's paths, so the source is matched by its last directories: the ones under
 * which the project holds the most of the files the report covers.
 */
final readonly class ReportRoot
{
    private const int SAMPLE = 50;

    private function __construct(
        private string $directory,
    ) {}

    /**
     * @param string $source the source directory where the tests ran
     * @param list<ReportedFile> $files
     *
     * @return self|null null when the project holds none of the files under any of the source's
     *                   last directories
     */
    public static function find(Project $project, string $source, array $files): ?self
    {
        $parts = preg_split('#[/\\\\]#', $source, flags: PREG_SPLIT_NO_EMPTY);
        $parts = $parts === false ? [] : $parts;
        $sample = array_slice($files, 0, self::SAMPLE);
        $best = null;
        $found = 0;

        // The longest match first, so that it wins a tie.
        foreach (array_keys([...$parts, '']) as $skipped) {
            $root = new self(implode('/', array_slice($parts, $skipped)));
            $count = count(array_filter($sample, static fn(ReportedFile $file): bool => is_file($project->path($root->projectPath($file)))));

            if ($count > $found) {
                [$best, $found] = [$root, $count];
            }
        }

        return $best;
    }

    /**
     * @return string the file relative to the project root
     */
    public function projectPath(ReportedFile $file): string
    {
        return ltrim("{$this->directory}/{$file->path}", '/');
    }
}
