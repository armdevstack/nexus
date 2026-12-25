<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Analysis\Analyzer;
use Nexus\Impact\ImpactAnalyzer;
use Nexus\Project\BoundedCommand;
use Nexus\Project\Directories;
use Nexus\Project\DirectoryFailed;
use Nexus\Project\InvalidProject;
use Nexus\Project\Project;
use Nexus\Project\ProjectLoader;
use Nexus\Project\TestRunFailed;
use Nexus\Project\TestSuite;
use Throwable;

/**
 * Replays the commits of a project against its tests. Before each commit it runs every test
 * with coverage; then it runs the same tests on the code the commit left, with the test files
 * as they were, and checks that the command `impact` prints for the change runs each test that
 * passed before and fails now. Unlike {@see Backtest}, it runs the project's code: its tests,
 * and the composer plugins its dependencies bring.
 */
final readonly class TestBacktest
{
    private const string ENVIRONMENT_FILES = '.env*';

    /**
     * Built from the Nexus services it measures, what installs and runs the tests of the
     * project, and the command that runs git with a time limit.
     *
     * @param TestSuite $suite asks the PHP of the project for its coverage driver
     * @param Directories $directories creates the directories of the .env files, removes the
     *                                 test files a commit added, and the logs and reports when
     *                                 the replay ends
     */
    public function __construct(
        private ProjectLoader $loader,
        private Analyzer $analyzer,
        private ImpactAnalyzer $impact,
        private TestSuite $suite,
        private Dependencies $dependencies,
        private TestRuns $runs,
        private Directories $directories,
        private BoundedCommand $git,
    ) {}

    /**
     * @param string $clone a git clone of a Laravel project
     * @param string $php the PHP that installs and runs the tests of the project, with PCOV or
     *                    Xdebug
     * @param string $composer the composer script, which that PHP runs
     * @param callable(TestCommitResult): bool $measured called after each commit; the replay
     *                                                 stops when it returns false, and leaves
     *                                                 the commit out when it failed, as the
     *                                                 signal that stops it stops the tests too
     *
     * @throws BacktestFailed
     * @throws InvalidProject when the clone is not a Laravel project
     * @throws TestRunFailed when the PHP loads no coverage driver
     * @throws DirectoryFailed when the logs and reports cannot be removed
     */
    public function run(string $clone, string $ref, int $count, string $php, string $composer, callable $measured): TestProjectResult
    {
        $directory = realpath($clone);

        if ($directory === false || ! is_dir($directory)) {
            throw BacktestFailed::notFound($clone);
        }

        $history = new GitHistory($this->git, $directory);
        $head = $history->resolve($ref);
        $worktree = Worktree::open($history, $head);
        $logs = $this->logDirectory();
        $results = [];

        try {
            $project = $this->loader->load($worktree->directory, $php);
            $replay = new TestReplay($history, $worktree, $php, $composer, $this->suite->driver($project), $history->ignored(self::ENVIRONMENT_FILES), $logs);
            $commits = $history->commits($head, $count, $project->testDirectories());

            if ($commits === []) {
                throw BacktestFailed::noCodeCommits($clone, $ref);
            }

            foreach ($commits as $commit) {
                $result = $this->measure($replay, $commit);
                $continues = $measured($result);

                if ($continues || $result->failure === null) {
                    $results[] = $result;
                }

                if (! $continues) {
                    break;
                }
            }
        } finally {
            // The logs go even when the worktree cannot be removed.
            try {
                $worktree->remove();
            } finally {
                $this->directories->remove($logs);
            }
        }

        return new TestProjectResult(basename($directory), $head, $results, $history->isShallow());
    }

    /**
     * A new directory, outside the worktree, for the logs and the coverage report of each run.
     * The replay removes it when it ends; when PHP exits before, as after a second Ctrl-C, its
     * shutdown removes it.
     */
    private function logDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/nexus-test-backtest-' . bin2hex(random_bytes(8));
        $directories = $this->directories;

        register_shutdown_function(static function () use ($directories, $directory): void {
            try {
                $directories->remove($directory);
            } catch (DirectoryFailed) {
                // Exiting anyway; what is left stays in the temporary directory.
            }
        });

        return $directory;
    }

    private function measure(TestReplay $replay, string $commit): TestCommitResult
    {
        try {
            $before = $this->runs->withCoverage($this->checkout($replay, "{$commit}^"), $replay->driver, $replay->logBefore(), $replay->report());
            $project = $this->checkout($replay, $commit);
            $this->restoreTests($replay, $commit, $project->testDirectories());
            $selection = $this->impact->analyze($this->analyzer->analyze($project), "{$commit}^", $replay->report())->tests;
            $after = $this->runs->withoutCoverage($project, $replay->logAfter());
        } catch (Throwable $failure) {
            // A real commit whose tests cannot run, or that Nexus crashes on, is what the replay
            // reports, not what stops it.
            return TestCommitResult::failed($commit, $failure::class . ': ' . $failure->getMessage());
        }

        return $selection === null
            ? TestCommitResult::failed($commit, 'impact read no coverage report.')
            : TestCommitResult::measured($commit, $before, $after, PrintedCommand::of($selection));
    }

    /**
     * Checks the commit out without what earlier runs of the tests left, with the .env files of
     * the clone, and installs its dependencies.
     *
     * @throws BacktestFailed
     * @throws InvalidProject
     * @throws DirectoryFailed
     */
    private function checkout(TestReplay $replay, string $commit): Project
    {
        $replay->worktree->checkout($commit);
        $replay->worktree->clean();

        foreach ($replay->environmentFiles as $file) {
            $this->copy("{$replay->history->clone}/{$file}", "{$replay->worktree->directory}/{$file}");
        }

        $project = $this->loader->load($replay->worktree->directory, $replay->php);
        $this->dependencies->install($project, $replay->composer);

        return $project;
    }

    /**
     * Puts the tests back as they were before the commit: the test files it changed or deleted
     * as its parent holds them, and without those it added.
     *
     * @param list<string> $directories the directories of the tests, relative to the project
     *
     * @throws BacktestFailed
     * @throws DirectoryFailed
     */
    private function restoreTests(TestReplay $replay, string $commit, array $directories): void
    {
        // Without a directory git would list every file the commit changed, code included.
        if ($directories === []) {
            return;
        }

        $changed = $replay->history->changedFiles($commit, $directories);
        $added = array_filter($changed, static fn(ChangedFile $file): bool => $file->status === 'A');
        $replay->worktree->restore("{$commit}^", array_values(array_map(static fn(ChangedFile $file): string => $file->path, array_diff_key($changed, $added))));

        foreach ($added as $file) {
            $this->directories->remove("{$replay->worktree->directory}/{$file->path}");
        }
    }

    /**
     * Copies a file of the clone that git ignores into the worktree, which lacks the directory
     * of one in an ignored directory, such as `.envs/testing`.
     *
     * @throws BacktestFailed
     * @throws DirectoryFailed
     */
    private function copy(string $from, string $to): void
    {
        $this->directories->create(dirname($to));

        if (! copy($from, $to)) {
            throw BacktestFailed::notCopied($from, $to);
        }
    }
}
