<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Console\TerminalStream;
use Nexus\Console\TerminalText;
use Nexus\Coverage\CoverageNotRecorded;
use Nexus\Coverage\CoverageRecorder;
use Nexus\Coverage\RecordedCoverage;
use Nexus\Project\CoverageDriver;
use Nexus\Project\DirectoryFailed;
use Nexus\Project\InvalidProject;
use Nexus\Project\Project;
use Nexus\Project\ProjectLoader;
use Nexus\Project\TestRunFailed;
use Nexus\Project\TestRunner;
use Nexus\Project\TestSuite;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `coverage` command: runs the project's tests with a coverage driver and keeps the XML
 * coverage report they write in `.nexus/coverage`. Unlike the other commands it runs project
 * code by design, so it has no --static.
 */
#[AsCommand(name: 'coverage', description: 'Run the tests of a Laravel project and write their coverage report to .nexus/coverage')]
final class CoverageCommand extends Command
{
    /**
     * @param TestSuite $suite finds the project's test runner and coverage driver
     * @param CoverageRecorder $recorder runs the tests and keeps their report
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly TestSuite $suite,
        private readonly CoverageRecorder $recorder,
    ) {
        parent::__construct();
    }

    /**
     * Takes the path of the project and --php, the PHP that runs its tests.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addProjectTo($this);
    }

    /**
     * Runs the tests, printing what the runner prints, and then where the report is. Exits
     * with 0 when every test passed and the report was written; 1 when the project, its test
     * runner or its coverage driver cannot be found, the run wrote no report, or tests failed,
     * in which case the report of the tests that ran is kept. Errors go to standard error.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $startedAt = hrtime(true);

        try {
            $project = ProjectOptions::project($input, $this->loader);
            $runner = $this->suite->runner($project);
            $driver = $this->suite->driver($project);
            $io->text(TerminalText::escape("Running the tests with {$runner->label()} and {$driver->label()}, on {$project->phpBinary}."));
            $io->newLine();
            $recorded = $this->record($project, $runner, $driver, $output);
        } catch (InvalidProject|TestRunFailed|DirectoryFailed|CoverageNotRecorded $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        return $this->summarize($recorded, $project, (hrtime(true) - $startedAt) / 1e9, $io);
    }

    /**
     * @throws InvalidProject
     * @throws DirectoryFailed
     * @throws CoverageNotRecorded
     */
    private function record(Project $project, TestRunner $runner, CoverageDriver $driver, OutputInterface $output): RecordedCoverage
    {
        $stream = new TerminalStream($output);

        try {
            return $this->recorder->record($project, $runner, $driver, $stream->write(...));
        } finally {
            $stream->finish();
        }
    }

    private function summarize(RecordedCoverage $recorded, Project $project, float $seconds, SymfonyStyle $io): int
    {
        $io->newLine();
        $size = sprintf(
            '%d %s over %d %s',
            $recorded->tests,
            $recorded->tests === 1 ? 'test' : 'tests',
            $recorded->files,
            $recorded->files === 1 ? 'file' : 'files',
        );
        $directory = TerminalText::escape($project->relativePath($recorded->directory));

        if (! $recorded->passed()) {
            $io->getErrorStyle()->warning("Some tests failed: the runner exited with code {$recorded->exitCode}. The coverage report of the tests that ran, {$size}, is in {$directory}.");

            return self::FAILURE;
        }

        $io->success(sprintf('Wrote the coverage report of %s to %s in %.1f s.', $size, $directory, $seconds));

        return self::SUCCESS;
    }
}
