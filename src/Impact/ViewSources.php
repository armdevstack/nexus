<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Laravel\ViewNames;
use Nexus\Project\PhpFiles;
use Nexus\Project\Project;

/**
 * Reads the source of each view of the project, the one Laravel finds by the name of the view.
 */
final readonly class ViewSources
{
    /**
     * @param PhpFiles $files lists the view files
     * @param ViewNames $names names the view of a file
     */
    public function __construct(
        private PhpFiles $files,
        private ViewNames $names,
    ) {}

    /**
     * Notes the files it cannot read, as `PhpFiles` does.
     *
     * @return array<string, array{string, string}> each view by name => its file, relative to
     *                                              the project, and its source, sorted by name
     */
    public function read(Project $project, DiagnosticScope $diagnostics): array
    {
        $directory = $project->path(ViewNames::DIRECTORY);
        $sources = [];

        foreach (is_dir($directory) ? $this->files->in($project, [$directory], $diagnostics) : [] as $file) {
            $path = $project->relativePath($file);
            $view = $this->names->ofPath($path);
            $code = $view === null ? null : $project->read($path);

            // Laravel looks for a Blade view before a PHP view of the same name, as the sorted
            // files come: posts/index.blade.php before posts/index.php.
            if ($view !== null && $code !== null) {
                $sources[$view] ??= [$path, $code];
            }
        }

        ksort($sources, SORT_STRING);

        return $sources;
    }
}
