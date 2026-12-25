<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\TestFilterName;
use Nexus\Graph\Confidence;

/**
 * Collects the tests a change selects, keeping for each test its most confident reason.
 */
final class SelectedTests
{
    /**
     * @var array<string, SelectedTest> by test id
     */
    private array $tests = [];

    /**
     * @var array<string, list<TestFilterName>|null> each file => the classes it declares, as
     *                                               the filter of its test runner knows them;
     *                                               null when Nexus cannot read the file
     */
    private array $unknownTestFiles = [];

    /**
     * @var array<string, true>
     */
    private array $untested = [];

    /**
     * @var array<string, true>
     */
    private array $notCovered = [];

    /**
     * @var array<string, true>
     */
    private array $shared = [];

    /**
     * Selects the tests for one reason. A test already selected keeps its reason unless the
     * new one is more confident, so among equals the first reason added stays.
     *
     * @param list<CoveredTest> $tests
     * @param string $because why, as the report shows it, such as
     *                        `ran App\Models\Post, whose class body changed`
     */
    public function add(array $tests, Confidence $confidence, string $because): void
    {
        foreach ($tests as $test) {
            $current = $this->tests[$test->id] ?? null;

            if ($current === null || $confidence->isStrongerThan($current->confidence)) {
                $this->tests[$test->id] = new SelectedTest($test, $confidence, $because);
            }
        }
    }

    /**
     * Notes a changed test file the coverage report lists no test of, such as a new one, to run
     * as a whole.
     *
     * @param list<TestFilterName>|null $classes the classes it declares, as the filter of its
     *                                           test runner knows them; null when Nexus cannot
     *                                           read the file
     */
    public function addUnknownTestFile(string $path, ?array $classes): void
    {
        $this->unknownTestFiles[$path] = $classes;
    }

    /**
     * Notes changed code that no test ran.
     *
     * @param string $code the method as `Class::method`, the class, or the file relative to the
     *                     project
     */
    public function addUntested(string $code): void
    {
        $this->untested[$code] = true;
    }

    /**
     * Notes a changed file the coverage report does not cover, such as a Blade view or a file
     * outside its source directory, so no test is selected for it.
     */
    public function addNotCovered(string $path): void
    {
        $this->notCovered[$path] = true;
    }

    /**
     * Notes a changed file every test can depend on, such as composer.lock or an abstract test
     * class, so every test is to run.
     */
    public function addShared(string $path): void
    {
        $this->shared[$path] = true;
    }

    /**
     * The selection so far: the tests by id, and each list of noted files and code sorted.
     */
    public function selection(): TestSelection
    {
        ksort($this->tests, SORT_STRING);

        $classes = array_values($this->unknownTestFiles);

        return new TestSelection(
            array_values($this->tests),
            $this->sorted(array_fill_keys(array_keys($this->unknownTestFiles), true)),
            $this->sorted($this->untested),
            $this->sorted($this->notCovered),
            $this->sorted($this->shared),
            in_array(null, $classes, true) ? null : array_merge(...array_filter($classes, static fn(?array $declared): bool => $declared !== null)),
        );
    }

    /**
     * @param array<string, true> $set
     *
     * @return list<string>
     */
    private function sorted(array $set): array
    {
        $items = array_map(strval(...), array_keys($set));
        sort($items, SORT_STRING);

        return $items;
    }
}
