<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Impact\TestSelection;

/**
 * The tests that the command `impact` prints to run its selection runs: every test when a
 * file every test can depend on changed, else the tests in the files it names that its
 * `--filter` matches, or all of them without one, as PHPUnit and Pest pick them.
 */
final readonly class PrintedCommand
{
    /**
     * @param bool $runsEveryTest whether the command is `php artisan test` alone
     * @param array<string, true> $files the files the command names, relative to the project
     */
    private function __construct(
        public bool $runsEveryTest,
        private array $files,
        private ?string $filter,
    ) {}

    /**
     * The command printed for the tests `impact` selected.
     */
    public static function of(TestSelection $selection): self
    {
        return new self($selection->runsEveryTest(), array_fill_keys($selection->files(), true), $selection->filter());
    }

    /**
     * Whether the command runs the test.
     */
    public function runs(RanTest $test): bool
    {
        if ($this->runsEveryTest) {
            return true;
        }

        if ($test->file === null || ! isset($this->files[$test->file])) {
            return false;
        }

        return $this->filter === null || preg_match($this->filter, $test->key()) === 1;
    }
}
