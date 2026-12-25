<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * Which tests ran which code, as a coverage report recorded it.
 */
final readonly class TestCoverage
{
    /**
     * @param array<string, CoveredTest> $tests by id
     * @param array<string, list<string>> $methods "class::method", lowercase => the ids of the
     *                                             tests that ran a line of the method
     * @param array<string, list<string>> $files every file the report covers, relative to the
     *                                           project => the ids of the tests that ran a line of it
     */
    public function __construct(
        public array $tests,
        private array $methods,
        private array $files,
    ) {}

    /**
     * @return list<CoveredTest> the tests that ran a line of the method, sorted by id; none
     *                           for a method the report does not know, see {@see knowsMethod()}
     */
    public function testsRunningMethod(string $class, string $method): array
    {
        return $this->testsOf($this->methods[strtolower("{$class}::{$method}")] ?? []);
    }

    /**
     * @return list<CoveredTest> the tests that ran any method of the class
     */
    public function testsRunningClass(string $class): array
    {
        $prefix = strtolower("{$class}::");
        $ids = [];

        foreach ($this->methods as $method => $tests) {
            if (str_starts_with($method, $prefix)) {
                $ids += array_fill_keys($tests, true);
            }
        }

        return $this->testsOf(array_map(strval(...), array_keys($ids)));
    }

    /**
     * @return list<CoveredTest> the tests that ran any line of the file
     */
    public function testsRunningFile(string $path): array
    {
        return $this->testsOf($this->files[$path] ?? []);
    }

    /**
     * Whether the report knows the method, so that no test running it means none ran it: a
     * method added after the report is unknown.
     */
    public function knowsMethod(string $class, string $method): bool
    {
        return array_key_exists(strtolower("{$class}::{$method}"), $this->methods);
    }

    /**
     * @return list<CoveredTest> the tests the file holds
     */
    public function testsInFile(string $path): array
    {
        return array_values(array_filter($this->tests, static fn(CoveredTest $test): bool => $test->file === $path));
    }

    /**
     * Whether the report covers the file, so that no test running it means none ran it.
     */
    public function covers(string $path): bool
    {
        return array_key_exists($path, $this->files);
    }

    /**
     * @param list<string> $ids
     *
     * @return list<CoveredTest> sorted by id
     */
    private function testsOf(array $ids): array
    {
        $ids = array_unique($ids);
        sort($ids, SORT_STRING);

        return array_values(array_filter(array_map(fn(string $id): ?CoveredTest => $this->tests[$id] ?? null, $ids)));
    }
}
