<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * What the replay of the tests measured on one commit: the tests that passed before it, those
 * that its change of the code broke, and which of them the command `impact` printed runs.
 */
final readonly class TestCommitResult
{
    /**
     * @param string|null $failure why the commit could not be measured
     * @param int $passed the tests that passed before the change, each data set apart
     * @param int $run of them, those the command runs
     * @param bool $runsEveryTest whether `impact` said to run every test
     * @param list<string> $broken the tests that passed before the change and failed on the
     *                             code it left, by {@see RanTest::key()}, in the order they ran
     * @param list<string> $missed of them, those the command does not run
     */
    public function __construct(
        public string $commit,
        public ?string $failure = null,
        public int $passed = 0,
        public int $run = 0,
        public bool $runsEveryTest = false,
        public array $broken = [],
        public array $missed = [],
    ) {}

    /**
     * A commit whose tests ran before and after its change of the code, the same tests both
     * times, compared with the command `impact` printed for the change.
     */
    public static function measured(string $commit, TestRun $before, TestRun $after, PrintedCommand $command): self
    {
        $passed = self::byKey($before->passed());
        $broken = array_intersect_key(self::byKey($after->failed()), $passed);
        $missed = array_filter($broken, static fn(RanTest $test): bool => ! $command->runs($test));

        return new self(
            commit: $commit,
            passed: count($passed),
            run: count(array_filter($passed, $command->runs(...))),
            runsEveryTest: $command->runsEveryTest,
            broken: array_keys($broken),
            missed: array_keys($missed),
        );
    }

    /**
     * A commit that could not be measured, such as one whose tests stopped on a fatal error.
     *
     * @param string $failure why, as the report lists it
     */
    public static function failed(string $commit, string $failure): self
    {
        return new self($commit, $failure);
    }

    /**
     * @return float the share of the tests that passed before the change that the command
     *               runs; 0 when none passed
     */
    public function runShare(): float
    {
        return $this->passed === 0 ? 0.0 : $this->run / $this->passed;
    }

    /**
     * Whether the commit was measured and the command runs every test its change broke.
     */
    public function runsBrokenTests(): bool
    {
        return $this->failure === null && $this->missed === [];
    }

    /**
     * @param list<RanTest> $tests
     *
     * @return array<string, RanTest> the tests by key, the first of those that share one
     */
    private static function byKey(array $tests): array
    {
        $byKey = [];

        foreach ($tests as $test) {
            $byKey[$test->key()] ??= $test;
        }

        return $byKey;
    }
}
