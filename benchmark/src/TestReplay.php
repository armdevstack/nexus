<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Project\CoverageDriver;

/**
 * A replay of the tests of one project under way: the history of its clone, the worktree its
 * commits are checked out in, the PHP and the composer that install and run the tests, the
 * coverage driver of that PHP, the .env files of the clone, and the directory, outside the
 * worktree, of the logs and the coverage report of each run.
 */
final readonly class TestReplay
{
    /**
     * @param string $php the PHP that installs and runs the tests of the project
     * @param string $composer the composer script, which that PHP runs
     * @param list<string> $environmentFiles the .env files of the clone that git ignores,
     *                                       relative to its root
     * @param string $directory where the logs and the coverage report of each run go
     */
    public function __construct(
        public GitHistory $history,
        public Worktree $worktree,
        public string $php,
        public string $composer,
        public CoverageDriver $driver,
        public array $environmentFiles,
        public string $directory,
    ) {}

    /**
     * The JUnit log of the run before the change.
     */
    public function logBefore(): string
    {
        return "{$this->directory}/before.xml";
    }

    /**
     * The JUnit log of the run on the code the change left.
     */
    public function logAfter(): string
    {
        return "{$this->directory}/after.xml";
    }

    /**
     * The coverage report of the run before the change, from which `impact` picks the tests.
     */
    public function report(): string
    {
        return "{$this->directory}/coverage";
    }
}
