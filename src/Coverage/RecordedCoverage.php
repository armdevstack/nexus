<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * A coverage report that a run of the project's tests wrote, and how the run ended.
 */
final readonly class RecordedCoverage
{
    /**
     * @param string $directory the absolute path of the report
     * @param int $exitCode the test runner's exit code: 0 when every test passed
     * @param int $tests the tests the report names
     * @param int $files the files it covers
     */
    public function __construct(
        public string $directory,
        public int $exitCode,
        public int $tests,
        public int $files,
    ) {}

    /**
     * Whether every test passed. A run with failures still writes a report of the tests that
     * ran.
     */
    public function passed(): bool
    {
        return $this->exitCode === 0;
    }
}
