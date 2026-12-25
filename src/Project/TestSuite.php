<?php

declare(strict_types=1);

namespace Nexus\Project;

use Closure;
use Symfony\Component\Process\Process;

/**
 * Runs the project's tests in a subprocess, with the PHP chosen for the project and a coverage
 * driver, so that the test runner writes its XML coverage report. Besides artisan, the only way
 * Nexus runs project code, and only when asked to.
 */
final readonly class TestSuite
{
    private const string DRIVER_PROBE = "echo PHP_EOL, extension_loaded('pcov') ? 'pcov' : (extension_loaded('xdebug') ? 'xdebug' : 'none');";

    /**
     * @param BoundedCommand $probe asks the project's PHP which coverage driver it loads
     */
    public function __construct(
        private BoundedCommand $probe,
    ) {}

    /**
     * The test runner the project installed.
     *
     * @throws TestRunFailed when it has neither Pest nor PHPUnit in vendor/bin
     */
    public function runner(Project $project): TestRunner
    {
        return TestRunner::of($project) ?? throw TestRunFailed::noRunner($project->root);
    }

    /**
     * The coverage driver the project's PHP loads, PCOV first, as PHPUnit picks it.
     *
     * @throws TestRunFailed when it loads neither PCOV nor Xdebug, or cannot be asked
     */
    public function driver(Project $project): CoverageDriver
    {
        try {
            $process = $this->probe->run([$project->phpBinary, '-r', self::DRIVER_PROBE], $project->root);
        } catch (CommandStopped $stopped) {
            throw TestRunFailed::driverUnknown($project->phpBinary, $stopped->getMessage());
        }

        if (! $process->isSuccessful()) {
            throw TestRunFailed::driverUnknown($project->phpBinary, trim($process->getErrorOutput() . $process->getOutput()));
        }

        // PHP prints startup warnings, such as a module loaded twice, before the answer.
        $lines = explode("\n", trim($process->getOutput()));

        return CoverageDriver::tryFrom(end($lines)) ?? throw TestRunFailed::noCoverageDriver($project->phpBinary);
    }

    /**
     * Runs every test and has the runner write its XML coverage report, passing on what the
     * runner prints as it prints it. There is no timeout: the run takes as long as the tests.
     *
     * @param string $reportDirectory the absolute path of the directory the runner writes the
     *                                report into
     * @param Closure(string): void $output receives what the runner prints, in pieces
     *
     * @return int the runner's exit code: 0 when every test passed
     */
    public function run(Project $project, TestRunner $runner, CoverageDriver $driver, string $reportDirectory, Closure $output): int
    {
        $process = new Process(
            [$project->phpBinary, ...$driver->phpArguments($project), $runner->value, '--colors=never', "--coverage-xml={$reportDirectory}"],
            $project->root,
            $driver->environment(),
            timeout: null,
        );

        return $process->run(static function (string $type, string $text) use ($output): void {
            $output($text);
        });
    }
}
