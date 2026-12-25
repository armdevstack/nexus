<?php

declare(strict_types=1);

namespace Nexus\Discovery\Resource;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Project\Project;

/**
 * The files whose code may use the project's classes: the files of the project classes and
 * traits, such as a controller split into traits, and the routes files, whose closures may
 * answer a request themselves.
 */
final readonly class CodeFiles
{
    private const string ROUTES = 'routes';

    /**
     * @return list<string> paths relative to the root, sorted, each once; a routes file that
     *                      links outside the project is reported and left out
     */
    public function of(Project $project, ClassIndex $classes, DiagnosticScope $diagnostics): array
    {
        $files = array_map(static fn(ClassInfo $class): string => $class->location->file, [...$classes->all(), ...$classes->traits()]);

        foreach ($project->glob(self::ROUTES . '/*.php') as $path) {
            if ($project->contains($path)) {
                $files[] = $project->relativePath($path);
            } else {
                $diagnostics->notice("{$project->relativePath($path)} links to a file outside the project and is not read.");
            }
        }

        $files = array_values(array_unique($files));
        sort($files, SORT_STRING);

        return $files;
    }
}
