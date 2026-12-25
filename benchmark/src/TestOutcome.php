<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * How a test ended in a run of the test suite.
 */
enum TestOutcome: string
{
    case Passed = 'passed';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
