<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * What the backtest measured on one commit.
 */
final readonly class CommitResult
{
    /**
     * @param string|null $failure why the commit could not be measured
     * @param array<string, int> $notTraced the PHP files Nexus could not trace, by UntracedArea
     * @param int $actions the actions in the graph, affected or not
     * @param float $seconds the analysis and the impact together
     */
    public function __construct(
        public string $commit,
        public ?string $failure = null,
        public int $phpFiles = 0,
        public int $codeChanges = 0,
        public int $cosmetic = 0,
        public array $notTraced = [],
        public int $affectedActions = 0,
        public int $certainActions = 0,
        public int $actions = 0,
        public float $seconds = 0.0,
        public Agreement $methods = new Agreement(),
        public Agreement $bodies = new Agreement(),
    ) {}

    /**
     * A commit that could not be measured, such as one Nexus crashed on.
     *
     * @param string $failure why, as the report lists it
     */
    public static function failed(string $commit, string $failure): self
    {
        return new self($commit, $failure);
    }

    /**
     * How many of the commit's PHP files that Nexus cannot trace yet sit in the area.
     */
    public function notTraced(UntracedArea $area): int
    {
        return $this->notTraced[$area->value] ?? 0;
    }

    /**
     * @return list<string> each change that only one of Nexus and the oracle found
     */
    public function disagreements(): array
    {
        return [
            ...array_map(static fn(string $method): string => "method only Nexus found: {$method}", $this->methods->onlyNexus),
            ...array_map(static fn(string $method): string => "method only the oracle found: {$method}", $this->methods->onlyOracle),
            ...array_map(static fn(string $class): string => "body only Nexus found: {$class}", $this->bodies->onlyNexus),
            ...array_map(static fn(string $class): string => "body only the oracle found: {$class}", $this->bodies->onlyOracle),
        ];
    }

    /**
     * Whether the commit was measured and Nexus placed exactly the methods and class bodies
     * the oracle found changed.
     */
    public function agrees(): bool
    {
        return $this->failure === null && $this->methods->isComplete() && $this->bodies->isComplete();
    }
}
