<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * A test the coverage report names.
 */
final readonly class CoveredTest
{
    /**
     * @param string $id the test as the report names it, such as `Tests\Unit\PostTest::test_title#draft`
     * @param string $name the test as a person reads it, such as `test_title#draft` or `it shows a post`
     * @param string|null $file its file relative to the project; null when it cannot be found
     * @param TestFilterName|null $filterName how the test runner's `--filter` knows it; null
     *                                        for a test no such filter runs, such as a PHPT test
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $file,
        public ?TestFilterName $filterName = null,
    ) {}
}
