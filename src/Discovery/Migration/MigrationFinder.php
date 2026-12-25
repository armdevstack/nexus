<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Project\Project;

/**
 * Finds the project's own migrations: the PHP files directly in `database/migrations`. A link
 * to a file outside the project is reported and not read.
 */
final readonly class MigrationFinder
{
    private const string DIRECTORY = 'database/migrations';

    /**
     * @return list<MigrationFile> in the order Laravel runs them
     */
    public function find(Project $project, DiagnosticScope $diagnostics): array
    {
        $paths = $project->glob(self::DIRECTORY . '/*.php');
        sort($paths, SORT_STRING);
        $files = [];

        foreach ($paths as $path) {
            if ($project->contains($path)) {
                $files[] = MigrationFile::in($project, $path);

                continue;
            }

            $diagnostics->notice("{$project->relativePath($path)} links to a file outside the project and is not read.");
        }

        return $files;
    }
}
