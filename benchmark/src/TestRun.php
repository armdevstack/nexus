<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * The tests one run of a project's test suite ran, each with how it ended.
 */
final readonly class TestRun
{
    /**
     * @param list<RanTest> $tests in the order the run listed them
     */
    public function __construct(
        public array $tests,
    ) {}

    /**
     * @return list<RanTest> the tests that passed, in the order the run listed them
     */
    public function passed(): array
    {
        return $this->withOutcome(TestOutcome::Passed);
    }

    /**
     * @return list<RanTest> the tests that failed or ended in an error, in the order the run
     *                       listed them
     */
    public function failed(): array
    {
        return $this->withOutcome(TestOutcome::Failed);
    }

    /**
     * @return list<RanTest>
     */
    private function withOutcome(TestOutcome $outcome): array
    {
        return array_values(array_filter($this->tests, static fn(RanTest $test): bool => $test->outcome === $outcome));
    }
}
