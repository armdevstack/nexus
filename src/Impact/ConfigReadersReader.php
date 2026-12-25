<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\ConfigReads;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;

/**
 * Reads once which methods of the project read which config keys, for the config changes of
 * an impact run to reach them.
 */
final readonly class ConfigReadersReader
{
    /**
     * @param ClassSource $source reads the code of each class, trait and enum
     * @param ConfigReads $reads finds the config keys code reads
     */
    public function __construct(
        private ClassSource $source,
        private ConfigReads $reads,
    ) {}

    /**
     * Notes each read of a key built with no written text, at its line: any config change
     * then reaches its method.
     */
    public function read(ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): ConfigReaders
    {
        $byMethod = [];

        foreach ([...$classes->all(), ...$classes->traits(), ...$classes->enums()] as $class) {
            foreach ($this->readers($project, $class) as $reader) {
                $byMethod[strtolower("{$reader->class}::{$reader->method}")] = $reader;
                $this->noteUnknownKeys($reader, $class, $diagnostics);
            }
        }

        ksort($byMethod, SORT_STRING);

        return new ConfigReaders($byMethod);
    }

    /**
     * @return list<ConfigReader> the methods of the declaration that read config
     */
    private function readers(Project $project, ClassInfo $class): array
    {
        $readers = [];

        foreach ($this->source->declaration($project, $class)?->getMethods() ?? [] as $method) {
            $reads = $this->reads->in($method);

            if ($reads !== []) {
                $readers[] = new ConfigReader($class->name, $method->name->toString(), $reads);
            }
        }

        return $readers;
    }

    private function noteUnknownKeys(ConfigReader $reader, ClassInfo $class, DiagnosticScope $diagnostics): void
    {
        foreach ($reader->reads as $read) {
            if ($read->isPrefix && $read->key === '') {
                $diagnostics->notice(
                    "{$reader->class}::{$reader->method}() reads a config key built at runtime. A change to any config value counts as reaching it.",
                    new SourceLocation($class->location->file, $read->line),
                );
            }
        }
    }
}
