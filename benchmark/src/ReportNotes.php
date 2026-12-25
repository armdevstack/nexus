<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * The notes the backtest reports list under their tables, worded once for both: what one
 * commit of a project shows, and a clone whose history is cut short.
 */
final class ReportNotes
{
    /**
     * A note on a commit of the project, such as why it could not be measured.
     */
    public static function commit(string $project, string $commit, string $note): string
    {
        return "{$project} " . substr($commit, 0, 10) . " {$note}";
    }

    /**
     * The note on a shallow clone, whose commits can differ from those of a full clone.
     */
    public static function shallow(string $project): string
    {
        return "{$project} is a shallow clone, so a full clone may replay other commits. Fetch its whole history: git fetch --unshallow";
    }
}
