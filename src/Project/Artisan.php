<?php

declare(strict_types=1);

namespace Nexus\Project;

/**
 * Runs artisan commands of the project in a subprocess, with the PHP chosen for the project and
 * in its root, the only way Nexus runs project code.
 */
final readonly class Artisan
{
    /**
     * @param BoundedCommand $command runs artisan within a timeout and an output limit
     */
    public function __construct(
        private BoundedCommand $command,
    ) {}

    /**
     * Runs an artisan command, such as `route:list --json`, without colors or prompts.
     *
     * @return string what the command printed to its standard output
     *
     * @throws ArtisanFailed when the command exits with an error or is stopped
     */
    public function run(Project $project, string ...$arguments): string
    {
        $arguments = array_values($arguments);

        try {
            $process = $this->command->run([$project->phpBinary, 'artisan', ...$arguments, '--no-ansi', '--no-interaction'], $project->root);
        } catch (CommandStopped $stopped) {
            throw ArtisanFailed::stopped($arguments, $stopped);
        }

        if (! $process->isSuccessful()) {
            $errorOutput = $process->getErrorOutput();
            $output = $errorOutput !== '' ? $errorOutput : $process->getOutput();

            throw ArtisanFailed::exited($arguments, $process->getExitCode(), $output);
        }

        return $process->getOutput();
    }
}
