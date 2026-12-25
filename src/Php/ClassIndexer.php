<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Project\PhpFiles;
use Nexus\Project\Project;
use PhpParser\Node\Stmt\ClassLike;

/**
 * Builds the class index from the PHP files under the PSR-4 directories of the autoload
 * section of the project's composer.json; autoload-dev, which holds the tests, is not read.
 */
final readonly class ClassIndexer
{
    /**
     * @param PhpFiles $files lists the PHP files of the autoload directories
     */
    public function __construct(
        private PhpFileParser $parser,
        private PhpFiles $files,
    ) {}

    /**
     * Reads every class, trait, interface and enum the autoload directories declare. A file
     * that does not parse and an autoload directory outside the project are reported and
     * skipped; a name declared in several files is read from the one composer autoloads, else
     * the first by path, and the other files are reported.
     */
    public function index(Project $project, DiagnosticScope $diagnostics): ClassIndex
    {
        $classes = [];

        foreach ($this->files->in($project, $this->autoloadDirectories($project, $diagnostics), $diagnostics) as $file) {
            $relativePath = $project->relativePath($file);

            try {
                $parsed = $this->parser->parsedFile($file);
            } catch (UnparsableFile $exception) {
                $diagnostics->notice($exception->getMessage(), new SourceLocation($relativePath, $exception->sourceLine));

                continue;
            }

            array_push($classes, ...array_map(
                static fn(ClassLike $class): ClassInfo => ClassInfo::fromNode($class, (string) $class->namespacedName, $relativePath),
                $parsed->declarations,
            ));
        }

        return new ClassIndex($this->autoloaded($project, $classes, $diagnostics));
    }

    /**
     * @return list<string>
     */
    private function autoloadDirectories(Project $project, DiagnosticScope $diagnostics): array
    {
        $directories = [];

        foreach (array_unique(array_merge(...array_values($project->autoload))) as $directory) {
            $path = $project->path($directory);

            if (! is_dir($path)) {
                continue;
            }

            if (! $project->contains($path)) {
                $diagnostics->notice("Autoload directory {$directory} in composer.json is outside the project and is not read.");

                continue;
            }

            $directories[] = $path;
        }

        return $directories;
    }

    /**
     * @param list<ClassInfo> $classes in the order of their files
     *
     * @return list<ClassInfo> one declaration of each name: the one in the file composer
     *                         autoloads for it, else the first; any other file is reported
     */
    private function autoloaded(Project $project, array $classes, DiagnosticScope $diagnostics): array
    {
        $declarations = [];

        foreach ($classes as $class) {
            $declarations[strtolower($class->name)][] = $class;
        }

        $kept = [];

        foreach ($declarations as $declared) {
            $files = array_unique(array_map(static fn(ClassInfo $class): string => $class->location->file, $declared));
            $autoloaded = count($files) > 1 ? $this->autoloadedFile($project, $declared[0]->name) : null;
            $kept[] = $chosen = array_find($declared, static fn(ClassInfo $class): bool => $class->location->file === $autoloaded) ?? $declared[0];
            $reason = $chosen->location->file === $autoloaded ? 'which composer autoloads' : 'the first by path';

            foreach ($declared as $other) {
                if ($other->location->file !== $chosen->location->file) {
                    $diagnostics->notice("{$other->name} is declared again here; Nexus reads {$chosen->location->file}, {$reason}.", $other->location);
                }
            }
        }

        return $kept;
    }

    /**
     * @return string|null the file a PSR-4 prefix of composer.json maps the class to, relative
     *                     to the project; longer prefixes first, as composer tries them
     */
    private function autoloadedFile(Project $project, string $class): ?string
    {
        $prefixes = array_keys($project->autoload);
        usort($prefixes, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($prefixes as $prefix) {
            if (! str_starts_with($class, $prefix)) {
                continue;
            }

            $relative = strtr(substr($class, strlen($prefix)), '\\', '/') . '.php';

            foreach ($project->autoload[$prefix] as $directory) {
                $file = realpath($project->path($directory === '' ? $relative : "{$directory}/{$relative}"));

                if ($file !== false && $project->contains($file)) {
                    return $project->relativePath($file);
                }
            }
        }

        return null;
    }
}
