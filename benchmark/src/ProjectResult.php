<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * What the backtest measured on the history of one project.
 */
final readonly class ProjectResult
{
    /**
     * @param string $head the newest commit read
     * @param list<CommitResult> $commits newest first
     * @param int $peakMemoryBytes the most memory the backtest used while reading the project
     * @param bool $shallow whether the clone lacks older history, which can change the commits
     *                      replayed
     */
    public function __construct(
        public string $name,
        public string $head,
        public array $commits,
        public int $peakMemoryBytes,
        public bool $shallow = false,
    ) {}

    /**
     * The commits that were measured, newest first: those the placement and impact numbers
     * count.
     *
     * @return list<CommitResult>
     */
    public function measured(): array
    {
        return array_values(array_filter($this->commits, static fn(CommitResult $commit): bool => $commit->failure === null));
    }

    /**
     * The commits that could not be measured, each with its failure, newest first.
     *
     * @return list<CommitResult>
     */
    public function failed(): array
    {
        return array_values(array_filter($this->commits, static fn(CommitResult $commit): bool => $commit->failure !== null));
    }

    /**
     * How far Nexus and the oracle agree on the changed methods of all measured commits.
     */
    public function methods(): Agreement
    {
        return array_reduce($this->measured(), static fn(Agreement $sum, CommitResult $commit): Agreement => $sum->plus($commit->methods), new Agreement());
    }

    /**
     * How far Nexus and the oracle agree on the changed class bodies of all measured commits.
     */
    public function bodies(): Agreement
    {
        return array_reduce($this->measured(), static fn(Agreement $sum, CommitResult $commit): Agreement => $sum->plus($commit->bodies), new Agreement());
    }

    /**
     * Whether every commit was measured and Nexus placed each one as the oracle did.
     */
    public function agrees(): bool
    {
        return array_all($this->commits, static fn(CommitResult $commit): bool => $commit->agrees());
    }

    /**
     * @param callable(CommitResult): (int|float) $value
     *
     * @return float the value at the percentile (0 to 100) over the measured commits, by the
     *               nearest rank
     */
    public function percentile(callable $value, int $percentile): float
    {
        return Percentile::nearestRank(array_map($value, $this->measured()), $percentile);
    }

    /**
     * @param callable(CommitResult): int $part
     * @param callable(CommitResult): int $whole
     *
     * @return float the sum of the parts over the sum of the wholes, over the measured commits
     */
    public function share(callable $part, callable $whole): float
    {
        $wholes = array_sum(array_map($whole, $this->measured()));

        return $wholes === 0 ? 0.0 : array_sum(array_map($part, $this->measured())) / $wholes;
    }
}
