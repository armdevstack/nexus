<?php

declare(strict_types=1);

namespace Nexus\Project;

use Nexus\NexusException;

/**
 * Git could not tell what changed in the project: a git command exited with an error or was
 * stopped, or the base revision given cannot be passed to git.
 */
final class GitFailed extends NexusException
{
    /**
     * A base revision that is empty or starts with a dash, which git could take for an option.
     */
    public static function invalidBase(string $base): self
    {
        return new self("\"{$base}\" cannot be a base revision: name a branch, tag or commit that does not start with a dash.");
    }

    /**
     * The git command ran and exited with an error code; the message quotes the start of what
     * it printed.
     *
     * @param string $command the git command, such as `diff`
     * @param string $output what git printed to its error output
     */
    public static function exited(string $command, ?int $exitCode, string $output): self
    {
        $reason = CommandOutput::summary($output);
        $suffix = $reason === '' ? '.' : ": {$reason}";

        return new self("git {$command} exited with code {$exitCode}{$suffix}");
    }

    /**
     * Git names a file by a path that could lead out of the directory Nexus writes it in.
     */
    public static function unsafePath(string $path): self
    {
        return new self("git names a file \"{$path}\", which Nexus will not write: a path of a commit cannot be absolute or name ., .. or .git.");
    }

    /**
     * The git command printed what Nexus cannot read.
     *
     * @param string $command the git command, such as `cat-file`
     */
    public static function unreadable(string $command): self
    {
        return new self("git {$command} printed what Nexus cannot read.");
    }

    /**
     * The git command ran too long or printed too much and was stopped.
     *
     * @param string $command the git command, such as `diff`
     */
    public static function stopped(string $command, CommandStopped $stopped): self
    {
        return new self($stopped->describe("git {$command}"));
    }
}
