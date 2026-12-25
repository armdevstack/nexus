<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * The index.xml of a coverage report.
 */
final readonly class ReportIndex
{
    /**
     * @param string $source the directory the covered files were in where the tests ran
     * @param list<string> $tests the id of every test that ran covered code
     * @param list<ReportedFile> $files
     */
    public function __construct(
        public string $source,
        public array $tests,
        public array $files,
    ) {}
}
