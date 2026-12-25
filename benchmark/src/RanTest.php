<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * A test that a run of the test suite ran, one data set of it when it has data sets, as the
 * JUnit log of PHPUnit or Pest lists it.
 */
final readonly class RanTest
{
    /**
     * @param string $class the class of the test as the runner prints it: PHPUnit's class, or
     *                      for Pest the class without the `P\` it adds
     * @param string $name the method, or for Pest the description, with the data set, such as
     *                     `test_title with data set "draft"`
     * @param string|null $file the file of the class, relative to the project; null when the log
     *                          names none in the project
     */
    public function __construct(
        public string $class,
        public string $name,
        public ?string $file,
        public TestOutcome $outcome,
    ) {}

    /**
     * The test as the `--filter` of its runner matches it: the class, `::` and the name.
     */
    public function key(): string
    {
        return "{$this->class}::{$this->name}";
    }
}
