<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Project\BoundedCommand;
use Nexus\Project\CommandStopped;
use Nexus\Project\CoverageDriver;
use Nexus\Project\Directories;
use Nexus\Project\DirectoryFailed;
use Nexus\Project\Project;
use Nexus\Project\TestRunFailed;
use Nexus\Project\TestSuite;

/**
 * Runs every test of a project with the runner it installed and reads how each ended from the
 * JUnit log the runner writes. The tests are the project's own code: the replay of the tests
 * runs it, the replay of the placement never does.
 */
final readonly class TestRuns
{
    /**
     * @param TestSuite $suite tells which runner the project installed
     * @param BoundedCommand $command runs the tests with a time limit
     * @param Directories $directories removes what an earlier run wrote, and creates the
     *                                 directory of the log
     */
    public function __construct(
        private TestSuite $suite,
        private BoundedCommand $command,
        private JUnitLog $log,
        private Directories $directories,
    ) {}

    /**
     * Runs the tests and has the runner write their XML coverage report too, from which
     * `impact` picks the tests that ran a change.
     *
     * @param string $log the file the runner writes its JUnit log into
     * @param string $report the directory the runner writes the coverage report into
     *
     * @throws TestRunFailed when the project has no test runner
     * @throws BacktestFailed when the run was stopped or wrote no log
     * @throws DirectoryFailed when what an earlier run wrote cannot be removed
     */
    public function withCoverage(Project $project, CoverageDriver $driver, string $log, string $report): TestRun
    {
        // A report an earlier run left would be read as this one's.
        $this->directories->remove($report);

        return $this->run($project, $driver->phpArguments($project), $driver->environment(), ["--coverage-xml={$report}"], $log);
    }

    /**
     * Runs the tests without recording their coverage, which Xdebug is told to skip.
     *
     * @param string $log the file the runner writes its JUnit log into
     *
     * @throws TestRunFailed when the project has no test runner
     * @throws BacktestFailed when the run was stopped or wrote no log
     * @throws DirectoryFailed when what an earlier run wrote cannot be removed
     */
    public function withoutCoverage(Project $project, string $log): TestRun
    {
        return $this->run($project, [], ['XDEBUG_MODE' => 'off'], [], $log);
    }

    /**
     * @param list<string> $php arguments for the PHP binary, before the runner
     * @param array<string, string> $environment variables added to the inherited environment
     * @param list<string> $options options for the runner besides its log
     *
     * @throws TestRunFailed
     * @throws BacktestFailed
     * @throws DirectoryFailed
     */
    private function run(Project $project, array $php, array $environment, array $options, string $log): TestRun
    {
        $runner = $this->suite->runner($project);
        $arguments = ['--colors=never', "--log-junit={$log}", ...$options];
        $this->directories->remove($log);
        $this->directories->create(dirname($log));

        try {
            $process = $this->command->run([$project->phpBinary, ...$php, $runner->value, ...$arguments], $project->root, $environment);
        } catch (CommandStopped $stopped) {
            throw BacktestFailed::stopped([$runner->value, ...$arguments], $stopped);
        }

        if (! is_file($log)) {
            throw BacktestFailed::noLog($runner->label(), $process->getExitCode(), $process->getErrorOutput() . "\n" . $process->getOutput());
        }

        return $this->log->read($log, $project->root);
    }
}
