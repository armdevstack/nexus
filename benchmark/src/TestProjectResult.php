<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * What the replay of the tests measured on the history of one project.
 */
final readonly class TestProjectResult
{
    /**
     * @param string $head the newest commit read
     * @param list<TestCommitResult> $commits newest first
     * @param bool $shallow whether the clone lacks older history, which can change the commits
     *                      replayed
     */
    public function __construct(
        public string $name,
        public string $head,
        public array $commits,
        public bool $shallow = false,
    ) {}

    /**
     * The commits that were measured, newest first: those the numbers count.
     *
     * @return list<TestCommitResult>
     */
    public function measured(): array
    {
        return array_values(array_filter($this->commits, static fn(TestCommitResult $commit): bool => $commit->failure === null));
    }

    /**
     * The commits that could not be measured, each with its failure, newest first.
     *
     * @return list<TestCommitResult>
     */
    public function failed(): array
    {
        return array_values(array_filter($this->commits, static fn(TestCommitResult $commit): bool => $commit->failure !== null));
    }

    /**
     * How many measured commits broke a test.
     */
    public function breaking(): int
    {
        return count(array_filter($this->measured(), static fn(TestCommitResult $commit): bool => $commit->broken !== []));
    }

    /**
     * How many tests the measured commits broke, a test broken by two commits twice.
     */
    public function broken(): int
    {
        return array_sum(array_map(static fn(TestCommitResult $commit): int => count($commit->broken), $this->measured()));
    }

    /**
     * How many of the broken tests the command printed for their commit runs.
     */
    public function brokenRun(): int
    {
        return $this->broken() - array_sum(array_map(static fn(TestCommitResult $commit): int => count($commit->missed), $this->measured()));
    }

    /**
     * @return float the share of the broken tests that the command printed for their commit
     *               runs; 1 when no test broke
     */
    public function recall(): float
    {
        return $this->broken() === 0 ? 1.0 : $this->brokenRun() / $this->broken();
    }

    /**
     * How many measured commits `impact` said to run every test for.
     */
    public function runningEveryTest(): int
    {
        return count(array_filter($this->measured(), static fn(TestCommitResult $commit): bool => $commit->runsEveryTest));
    }

    /**
     * @param callable(TestCommitResult): (int|float) $value
     *
     * @return float the value at the percentile (0 to 100) over the measured commits, by the
     *               nearest rank
     */
    public function percentile(callable $value, int $percentile): float
    {
        return Percentile::nearestRank(array_map($value, $this->measured()), $percentile);
    }

    /**
     * Whether every commit was measured and the command printed for each runs every test its
     * change broke.
     */
    public function runsBrokenTests(): bool
    {
        return array_all($this->commits, static fn(TestCommitResult $commit): bool => $commit->runsBrokenTests());
    }
}
