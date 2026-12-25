<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Laravel\AnonymousComponentPath;
use Nexus\Laravel\AnonymousComponentPaths;
use Nexus\Laravel\ViewNames;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;

/**
 * Reads the directories the classes of the project, its service providers among them,
 * register for anonymous Blade components.
 */
final readonly class AnonymousComponentPathsReader
{
    /**
     * @param ClassSource $source reads the code of each class
     * @param AnonymousComponentPaths $paths finds the registrations in code
     * @param ViewNames $names tells a directory of the views of the project
     */
    public function __construct(
        private ClassSource $source,
        private AnonymousComponentPaths $paths,
        private ViewNames $names,
    ) {}

    /**
     * Notes a registration whose directory Nexus cannot read, and one of a directory outside
     * `resources/views`, whose views Nexus does not read: the components in either are not
     * found.
     *
     * @return list<AnonymousComponentPath> the directories in `resources/views`, in the order
     *                                      of the classes and their code
     */
    public function read(ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): array
    {
        $paths = array_merge(...array_map(fn(ClassInfo $class): array => $this->registered($class, $project), $classes->all()));

        return array_values(array_filter($paths, fn(AnonymousComponentPath $path): bool => ! $this->noteUnfollowed($path, $diagnostics)));
    }

    /**
     * @return list<AnonymousComponentPath> the directories the class registers, read only from
     *                                      a file that spells the registration
     */
    private function registered(ClassInfo $class, Project $project): array
    {
        $file = $class->location->file;
        $declaration = $this->paths->mentionedIn($project->read($file) ?? '') ? $this->source->declaration($project, $class) : null;

        return $declaration === null ? [] : $this->paths->in($declaration, $file);
    }

    /**
     * @return bool whether the components of the directory are not followed
     */
    private function noteUnfollowed(AnonymousComponentPath $path, DiagnosticScope $diagnostics): bool
    {
        $message = match (true) {
            $path->directory === null => 'Cannot read the directory this registers for anonymous Blade components; the components in it are not found.',
            $this->names->ofDirectory($path->directory) === null => "Nexus reads the views in resources/views only, so the anonymous Blade components in {$path->directory} are not found.",
            default => null,
        };

        if ($message !== null) {
            $diagnostics->notice($message, $path->location);
        }

        return $message !== null;
    }
}
