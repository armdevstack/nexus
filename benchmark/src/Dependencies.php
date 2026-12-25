<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Project\BoundedCommand;
use Nexus\Project\CommandStopped;
use Nexus\Project\Directories;
use Nexus\Project\DirectoryFailed;
use Nexus\Project\Project;

/**
 * Installs the composer dependencies of a project as its composer.lock names them, so its
 * tests can run. Composer runs on the PHP chosen for the project and without the scripts of
 * composer.json, so no project code runs while it installs.
 */
final readonly class Dependencies
{
    private const array INSTALL = ['install', '--no-interaction', '--no-progress', '--no-scripts', '--no-ansi'];

    /**
     * What Laravel compiled from the packages installed before, which
     * `Illuminate\Foundation\ComposerScripts::clearCompiled()` removes once composer has
     * written the autoloader, so that the next boot reads the packages again.
     */
    private const array COMPILED = ['bootstrap/cache/config.php', 'bootstrap/cache/services.php', 'bootstrap/cache/packages.php'];

    /**
     * @param BoundedCommand $command runs composer with a time limit
     * @param Directories $directories removes what Laravel compiled
     */
    public function __construct(
        private BoundedCommand $command,
        private Directories $directories,
    ) {}

    /**
     * @param string $composer the composer script, which the PHP of the project runs
     *
     * @throws BacktestFailed when composer fails or is stopped
     * @throws DirectoryFailed when what Laravel compiled cannot be removed
     */
    public function install(Project $project, string $composer): void
    {
        try {
            $process = $this->command->run([$project->phpBinary, $composer, ...self::INSTALL], $project->root);
        } catch (CommandStopped $stopped) {
            throw BacktestFailed::stopped(['composer', ...self::INSTALL], $stopped);
        }

        if (! $process->isSuccessful()) {
            throw BacktestFailed::composer($process->getErrorOutput() . "\n" . $process->getOutput());
        }

        foreach (self::COMPILED as $file) {
            $this->directories->remove($project->path($file));
        }
    }
}
