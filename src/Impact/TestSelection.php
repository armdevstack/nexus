<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Coverage\TestFilter;
use Nexus\Coverage\TestFilterName;

/**
 * The tests to run for a change, and the changed code no test runs.
 */
final readonly class TestSelection
{
    /**
     * @param list<SelectedTest> $tests sorted by id
     * @param list<string> $unknownTestFiles changed test files the coverage report lists no test
     *                                      of, such as new ones, sorted
     * @param list<string> $untested changed methods, classes and files no test ran, sorted
     * @param list<string> $notCovered changed PHP files the coverage report does not cover, sorted
     * @param list<string> $shared changed files every test can depend on, such as composer.lock,
     *                             phpunit.xml or tests/TestCase.php, sorted: when any changed,
     *                             every test is to run
     * @param list<TestFilterName>|null $unknownTestClasses the classes the unknown test files
     *                                                      declare, as the filter of their
     *                                                      test runner knows them; null when
     *                                                      Nexus cannot read one of the files
     */
    public function __construct(
        public array $tests = [],
        public array $unknownTestFiles = [],
        public array $untested = [],
        public array $notCovered = [],
        public array $shared = [],
        public ?array $unknownTestClasses = [],
    ) {}

    /**
     * Whether a file every test can depend on changed, so the whole suite is to run; the
     * selected tests are still the ones to run first.
     */
    public function runsEveryTest(): bool
    {
        return $this->shared !== [];
    }

    /**
     * @return list<SelectedTest> the selected tests whose file Nexus cannot find, such as PHPT
     *                            tests or classes outside the PSR-4 namespaces, which
     *                            {@see files()} leaves out
     */
    public function withoutFile(): array
    {
        return array_values(array_filter($this->tests, static fn(SelectedTest $selected): bool => $selected->test->file === null));
    }

    /**
     * @return string|null the `--filter` of PHPUnit and Pest that runs, of the tests in
     *                     {@see files()}, the selected ones and every test of an unknown test
     *                     file, and no other; null when there is no such test, or when Nexus
     *                     cannot tell how the filter knows one, so the files are to run whole
     */
    public function filter(): ?string
    {
        $names = array_map(static fn(SelectedTest $selected): ?TestFilterName => $selected->test->filterName, array_filter($this->tests, static fn(SelectedTest $selected): bool => $selected->test->file !== null));

        if ($this->unknownTestClasses === null || in_array(null, $names, true)) {
            return null;
        }

        return TestFilter::matching([...array_values(array_filter($names, static fn(?TestFilterName $name): bool => $name !== null)), ...$this->unknownTestClasses]);
    }

    /**
     * @return list<string> the files that hold the tests to run, relative to the project, sorted
     */
    public function files(): array
    {
        $files = [...$this->unknownTestFiles];

        foreach ($this->tests as $selected) {
            if ($selected->test->file !== null) {
                $files[] = $selected->test->file;
            }
        }

        $files = array_values(array_unique($files));
        sort($files, SORT_STRING);

        return $files;
    }
}
