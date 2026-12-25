<?php

declare(strict_types=1);

namespace Nexus\Project;

use Nexus\NexusException;

/**
 * An outside command that {@see BoundedCommand} stopped, because it ran past its timeout or
 * printed past its output limit.
 */
final class CommandStopped extends NexusException
{
    private function __construct(
        private readonly string $reason,
    ) {
        parent::__construct("The command {$reason}.");
    }

    /**
     * The command was still running when its time ran out.
     */
    public static function timedOut(float $timeoutSeconds): self
    {
        return new self("did not finish in {$timeoutSeconds} seconds");
    }

    /**
     * The command printed more than the output limit, and was stopped before it filled the
     * memory.
     */
    public static function printedTooMuch(float $limitMebibytes): self
    {
        return new self("printed more than {$limitMebibytes} MiB of output and was stopped");
    }

    /**
     * @return string the reason as a sentence about the named command
     */
    public function describe(string $command): string
    {
        return "{$command} {$this->reason}.";
    }
}
