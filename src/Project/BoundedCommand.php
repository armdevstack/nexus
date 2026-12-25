<?php

declare(strict_types=1);

namespace Nexus\Project;

use Closure;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs an outside command and stops it when it runs longer than the timeout or prints more
 * than the output limit, so neither a project nor a tool can hang Nexus or fill its memory.
 */
final readonly class BoundedCommand
{
    public const int MEBIBYTE = 1024 * 1024;

    /**
     * @param int $outputLimitBytes the output kept in memory; a command that prints more is stopped
     */
    public function __construct(
        private float $timeoutSeconds,
        private int $outputLimitBytes = 64 * self::MEBIBYTE,
    ) {}

    /**
     * @param list<string> $command
     * @param array<string, string|false> $environment variables added to the inherited
     *                                           environment; false removes one
     * @param string|null $input what the command reads from its standard input; null for
     *                           nothing
     *
     * @return Process the finished process, successful or not
     *
     * @throws CommandStopped
     */
    public function run(array $command, string $directory, array $environment = [], ?string $input = null): Process
    {
        $process = new Process($command, $directory, $environment === [] ? null : $environment, $input, $this->timeoutSeconds);

        try {
            $process->start();

            if ($process->waitUntil($this->outputCounter())) {
                $process->stop(0);

                throw CommandStopped::printedTooMuch($this->outputLimitBytes / self::MEBIBYTE);
            }

            $process->wait();
        } catch (ProcessTimedOutException) {
            throw CommandStopped::timedOut($this->timeoutSeconds);
        }

        return $process;
    }

    /**
     * @return Closure(string, string): bool true once the command has printed more than the limit
     */
    private function outputCounter(): Closure
    {
        $printed = 0;

        return function (string $type, string $output) use (&$printed): bool {
            $printed += strlen($output);

            return $printed > $this->outputLimitBytes;
        };
    }
}
