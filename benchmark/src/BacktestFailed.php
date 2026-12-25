<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\NexusException;
use Nexus\Project\CommandStopped;

/**
 * The backtest cannot go on with a project or a commit: the clone is missing or has no commit
 * to replay, git failed or was stopped, or a run of the project's tests left no log to read.
 */
final class BacktestFailed extends NexusException
{
    private const int LAST_LINES = 5;

    /**
     * A git command exited with an error, with what git printed on standard error.
     *
     * @param list<string> $arguments
     */
    public static function git(array $arguments, string $output): self
    {
        return new self('git ' . implode(' ', $arguments) . ' failed: ' . trim($output));
    }

    /**
     * A command, such as git, was stopped because it ran past its time limit or printed more
     * than the output limit.
     *
     * @param list<string> $command the program and its arguments
     */
    public static function stopped(array $command, CommandStopped $stopped): self
    {
        return new self($stopped->describe(implode(' ', $command)), previous: $stopped);
    }

    /**
     * The path given for a clone is not a directory.
     */
    public static function notFound(string $clone): self
    {
        return new self("Directory {$clone} does not exist.");
    }

    /**
     * The clone has no commit to replay from the ref back: none that is not a merge, changes a
     * PHP file and has its parent in the clone.
     */
    public static function noCommits(string $clone, string $ref): self
    {
        return new self("{$clone} has no commit before {$ref} that changes PHP files and has its parent in the clone. Fetch more history: git -C {$clone} fetch --deepen=200");
    }

    /**
     * The clone has no commit to replay against its tests from the ref back: none that is not
     * a merge, changes a PHP file outside the tests and has its parent in the clone.
     */
    public static function noCodeCommits(string $clone, string $ref): self
    {
        return new self("{$clone} has no commit before {$ref} that changes PHP files outside its tests and has its parent in the clone. Fetch more history: git -C {$clone} fetch --deepen=200");
    }

    /**
     * A file of the clone, such as its .env, could not be copied into the worktree.
     */
    public static function notCopied(string $from, string $to): self
    {
        return new self("{$from} could not be copied to {$to}.");
    }

    /**
     * Composer could not install the dependencies of the project as its composer.lock names
     * them, for example because a package cannot be downloaded.
     *
     * @param string $output what composer printed
     */
    public static function composer(string $output): self
    {
        return new self('composer install failed: ' . self::lastLines($output));
    }

    /**
     * A run of the tests ended without writing its JUnit log, for example because PHP stopped
     * on a fatal error.
     *
     * @param string $runner the runner, as its users write it
     * @param string $output what the runner printed
     */
    public static function noLog(string $runner, ?int $exitCode, string $output): self
    {
        return new self("{$runner} wrote no JUnit log; it exited with code " . ($exitCode ?? 'unknown') . ': ' . self::lastLines($output));
    }

    /**
     * The JUnit log a run of the tests wrote cannot be read: it is missing, or it is not the
     * XML that PHPUnit and Pest write.
     *
     * @param string $problem what is wrong, such as the error libxml gave
     */
    public static function unreadableLog(string $file, string $problem): self
    {
        return new self("{$file} is not a JUnit log of PHPUnit or Pest: {$problem}");
    }

    /**
     * The end of what a command printed, where it says why it failed, on one line.
     */
    private static function lastLines(string $output): string
    {
        $lines = array_values(array_filter(array_map(trim(...), explode("\n", $output)), static fn(string $line): bool => $line !== ''));

        return $lines === [] ? 'it printed nothing.' : implode(' ', array_slice($lines, -self::LAST_LINES));
    }
}
