<?php

declare(strict_types=1);

namespace Nexus\Coverage;

use Nexus\NexusException;
use Nexus\Project\TestRunner;

/**
 * A run of the tests that ended without a coverage report Nexus can read.
 */
final class CoverageNotRecorded extends NexusException
{
    /**
     * The runner wrote no index.xml: it stopped before the end, or phpunit.xml names no code to
     * cover.
     *
     * @param int $exitCode the runner's exit code
     */
    public static function noReport(TestRunner $runner, int $exitCode): self
    {
        return new self("{$runner->label()} exited with code {$exitCode} without writing a coverage report. Its output says why; phpunit.xml must also name the code to cover in a <source> element.");
    }

    /**
     * The runner wrote a report that Nexus cannot read.
     *
     * @param string $problem what is wrong with it
     */
    public static function unreadable(TestRunner $runner, string $problem): self
    {
        return new self("{$runner->label()} wrote a coverage report Nexus cannot read: {$problem}");
    }
}
