<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * How far Nexus and the oracle agree on a set of changes.
 */
final readonly class Agreement
{
    /**
     * @param list<string> $onlyNexus what Nexus found and the oracle did not
     * @param list<string> $onlyOracle what the oracle found and Nexus did not
     */
    public function __construct(
        public int $both = 0,
        public array $onlyNexus = [],
        public array $onlyOracle = [],
    ) {}

    /**
     * Compares the changes Nexus placed with those the oracle found, each keyed as
     * "class::method" for a method or as the class for a body, lowercase.
     *
     * @param array<string, true> $nexus
     * @param array<string, true> $oracle
     */
    public static function between(array $nexus, array $oracle): self
    {
        return new self(
            count(array_intersect_key($nexus, $oracle)),
            array_keys(array_diff_key($nexus, $oracle)),
            array_keys(array_diff_key($oracle, $nexus)),
        );
    }

    /**
     * The agreement over both sets of changes together, as a project adds up its commits.
     */
    public function plus(self $other): self
    {
        return new self($this->both + $other->both, [...$this->onlyNexus, ...$other->onlyNexus], [...$this->onlyOracle, ...$other->onlyOracle]);
    }

    /**
     * @return float the share of what Nexus found that the oracle found too
     */
    public function precision(): float
    {
        return $this->share($this->both, $this->both + count($this->onlyNexus));
    }

    /**
     * @return float the share of what the oracle found that Nexus found too
     */
    public function recall(): float
    {
        return $this->share($this->both, $this->both + count($this->onlyOracle));
    }

    /**
     * Whether Nexus and the oracle found exactly the same changes, with nothing that only one
     * of them found.
     */
    public function isComplete(): bool
    {
        return $this->onlyNexus === [] && $this->onlyOracle === [];
    }

    private function share(int $part, int $whole): float
    {
        return $whole === 0 ? 1.0 : $part / $whole;
    }
}
