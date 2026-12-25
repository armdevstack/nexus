<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * The report of one covered file: its classes and the tests that ran each of its lines.
 */
final readonly class FileReport
{
    /**
     * @param array<string, array<string, array{int, int}>> $methods class or trait name => method
     *                                                              name => first and last line
     * @param array<int, list<string>> $lines line => the ids of the tests that ran it
     */
    public function __construct(
        public array $methods,
        public array $lines,
    ) {}

    /**
     * @return array<string, list<string>> "class::method", lowercase => the ids of the tests
     *                                     that ran a line of the method
     */
    public function testsByMethod(): array
    {
        $tests = [];

        foreach ($this->methods as $class => $methods) {
            foreach ($methods as $method => [$start, $end]) {
                $tests[strtolower("{$class}::{$method}")] = $this->testsBetween($start, $end);
            }
        }

        return $tests;
    }

    /**
     * @return list<string> the ids of the tests that ran any line of the file
     */
    public function tests(): array
    {
        return $this->testsBetween(PHP_INT_MIN, PHP_INT_MAX);
    }

    /**
     * @return list<string>
     */
    private function testsBetween(int $start, int $end): array
    {
        $tests = [];

        foreach ($this->lines as $line => $ids) {
            if ($line >= $start && $line <= $end) {
                $tests += array_fill_keys($ids, true);
            }
        }

        return array_map(strval(...), array_keys($tests));
    }
}
