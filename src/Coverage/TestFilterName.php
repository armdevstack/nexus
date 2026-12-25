<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * How the `--filter` of PHPUnit and of Pest knows a test, without its data set: by its class
 * and its method, or, for a test of Pest, by the class Pest prints and the description of the
 * test.
 */
final readonly class TestFilterName
{
    /**
     * @param string $class the class, as PHPUnit names it or as Pest prints it
     * @param string|null $method the method, or the description of a test of Pest; null when
     *                            Nexus cannot tell it, so that every test of the class is to run
     */
    public function __construct(
        public string $class,
        public ?string $method,
    ) {}
}
