<?php

declare(strict_types=1);

namespace Nexus\Project;

use Nexus\NexusException;

/**
 * An artisan command of the project that exited with an error or was stopped, with a message
 * that names the command and says why.
 */
final class ArtisanFailed extends NexusException
{
    /**
     * The command ran and exited with an error code; the message quotes the start of what it
     * printed.
     *
     * @param list<string> $arguments
     * @param string $output what the command printed about the error
     */
    public static function exited(array $arguments, ?int $exitCode, string $output): self
    {
        $command = implode(' ', $arguments);
        $reason = CommandOutput::summary($output);
        $suffix = $reason === '' ? '.' : ": {$reason}";

        return new self("artisan {$command} exited with code {$exitCode}{$suffix}");
    }

    /**
     * The command ran too long or printed too much and was stopped.
     *
     * @param list<string> $arguments
     */
    public static function stopped(array $arguments, CommandStopped $stopped): self
    {
        return new self($stopped->describe('artisan ' . implode(' ', $arguments)));
    }
}
