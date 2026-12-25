<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Coverage\CoveredTest;
use Nexus\Graph\Confidence;

/**
 * A test to run, because it ran code that changed.
 */
final readonly class SelectedTest
{
    /**
     * @param Confidence $confidence observed when the coverage report shows the test running the
     *                               changed method, migration or file; certain when its own file
     *                               changed; inferred when it ran the class around a change
     * @param string $because what it ran that changed
     */
    public function __construct(
        public CoveredTest $test,
        public Confidence $confidence,
        public string $because,
    ) {}
}
