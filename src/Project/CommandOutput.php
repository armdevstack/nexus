<?php

declare(strict_types=1);

namespace Nexus\Project;

/**
 * Shortens what a failed command printed to the part worth quoting in an error.
 */
final class CommandOutput
{
    private const int SUMMARY_LENGTH = 300;

    /**
     * @return string the first two non-empty lines, cut to 300 characters
     */
    public static function summary(string $output): string
    {
        $lines = array_filter(
            array_map(trim(...), explode("\n", $output)),
            static fn(string $line): bool => $line !== '',
        );
        $summary = implode(' ', array_slice($lines, 0, 2));

        if (mb_strlen($summary) <= self::SUMMARY_LENGTH) {
            return $summary;
        }

        return mb_substr($summary, 0, self::SUMMARY_LENGTH) . '…';
    }
}
