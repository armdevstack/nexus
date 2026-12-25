<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Console\Report\Json;
use Nexus\Console\TerminalText;
use Nexus\Project\DirectoryFailed;
use Nexus\Project\InvalidProject;
use Nexus\Project\TestRunFailed;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\ExecutableFinder;

/**
 * The `test-backtest` command: replays the recent commits of each clone it is given against
 * the clone's tests, checks that the command `impact` printed for each change runs the tests
 * the change broke, and prints the tables as text, JSON or Markdown. It exits with 0 only when
 * every commit was measured and no broken test was left out.
 */
#[AsCommand(name: 'test-backtest', description: 'Replay the history of Laravel projects against their tests and check that impact runs the tests each change broke')]
final class TestBacktestCommand extends Command implements SignalableCommandInterface
{
    private const array FORMATS = ['text', 'json', 'markdown'];

    private const string BROKEN = 'Broken tests: does the command impact printed run them?';

    private const array BROKEN_COLUMNS = ['Project', 'Head', 'Commits', 'Failed', 'Breaking', 'Broken', 'Run', 'Recall'];

    private const string SELECTED = 'Tests per commit';

    private const array SELECTED_COLUMNS = ['Project', 'Passed before (p50)', 'Run (p50 / p90)', 'Every test'];

    private const string CAUGHT = 'The command impact printed runs every test the changes broke.';

    private const string MISSED = 'A test a change broke is missing from the command impact printed, or a commit could not be measured.';

    /**
     * Built from the backtest it runs and the version of Nexus its reports name.
     *
     * @param Interruption $interruption the signals that stop the replay
     */
    public function __construct(
        private readonly TestBacktest $backtest,
        private readonly string $version,
        private readonly Interruption $interruption = new Interruption(),
    ) {
        parent::__construct();
    }

    /**
     * Listens for Ctrl-C and SIGTERM when PHP can catch signals, so a stopped run still
     * removes its worktree and reports the commits measured so far.
     *
     * @return list<int>
     */
    #[Override]
    public function getSubscribedSignals(): array
    {
        return $this->interruption->signals();
    }

    /**
     * The first signal stops the replay once the commit being measured ends, which the signal
     * reaches too, through its tests; a second one exits at once with 128 plus the signal
     * number.
     */
    #[Override]
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        return $this->interruption->receive($signal);
    }

    /**
     * Takes the clones to replay; --commits caps the commits replayed in each, --ref names the
     * commit to start from, --php the PHP that installs and runs the tests, --composer the
     * composer it runs, and --format picks text, JSON or Markdown.
     */
    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('clones', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Git clones of Laravel projects')
            ->addOption('commits', null, InputOption::VALUE_REQUIRED, 'How many commits to replay in each project, newest first', '20')
            ->addOption('ref', null, InputOption::VALUE_REQUIRED, 'The commit to start from', 'HEAD')
            ->addOption('php', null, InputOption::VALUE_REQUIRED, 'PHP binary with PCOV or Xdebug that installs and runs the tests (default: the PHP running Nexus)', PHP_BINARY)
            ->addOption('composer', null, InputOption::VALUE_REQUIRED, 'The composer script that PHP runs (default: composer on the PATH)')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: ' . implode(', ', self::FORMATS), 'text');
    }

    /**
     * Replays the clones in turn, writing a mark per commit to standard error (`.` every broken
     * test is run, `M` a broken test is missing, `F` failed), then prints the report on
     * standard output. Exits with 0 when every commit was measured and no broken test was
     * missing, 1 when one was, a commit failed or a clone cannot be replayed, 2 for an invalid
     * option, and 128 plus the signal number when stopped.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $errors = $io->getErrorStyle();
        $format = $input->getOption('format');
        $commits = filter_var($input->getOption('commits'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ref = $input->getOption('ref');
        $php = $input->getOption('php');
        $composer = $input->getOption('composer') ?? new ExecutableFinder()->find('composer');
        $clones = $input->getArgument('clones');
        $clones = is_array($clones) ? array_filter($clones, is_string(...)) : [];

        if (! in_array($format, self::FORMATS, true) || $commits === false || ! is_string($ref) || ! is_string($php)) {
            $errors->error('The --format option must be text, json or markdown, and --commits a whole number above 0.');

            return self::INVALID;
        }

        if (! is_string($composer)) {
            $errors->error('Composer is not on the PATH. Name it with --composer.');

            return self::INVALID;
        }

        $projects = [];

        try {
            foreach ($clones as $clone) {
                $errors->write(TerminalText::escape(basename($clone)) . ' ');
                $projects[] = $this->backtest->run($clone, $ref, $commits, $php, $composer, function (TestCommitResult $commit) use ($errors): bool {
                    $errors->write($commit->failure !== null ? 'F' : ($commit->runsBrokenTests() ? '.' : 'M'));

                    return $this->interruption->exitCode() === null;
                });
                $errors->writeln('');

                if ($this->interruption->exitCode() !== null) {
                    $errors->warning('Stopped. The report covers the commits measured so far.');

                    break;
                }
            }
        } catch (BacktestFailed|InvalidProject|TestRunFailed|DirectoryFailed $failure) {
            $errors->writeln('');
            $errors->error(TerminalText::visible($failure->getMessage()));

            return self::FAILURE;
        }

        match ($format) {
            'json' => $this->renderJson($projects, $output),
            'markdown' => $this->renderMarkdown($projects, $commits, $output),
            default => $this->renderText($projects, $io),
        };

        return $this->interruption->exitCode() ?? ($this->caught($projects) ? self::SUCCESS : self::FAILURE);
    }

    /**
     * @param list<TestProjectResult> $projects
     */
    private function renderText(array $projects, SymfonyStyle $io): void
    {
        $io->title("Nexus for Laravel {$this->version} test backtest");
        ReportLayout::text($io, $this->tables($projects), $this->lists($projects));
        $this->caught($projects) ? $io->success(self::CAUGHT) : $io->warning(self::MISSED);
    }

    /**
     * @param list<TestProjectResult> $projects
     */
    private function renderMarkdown(array $projects, int $commits, OutputInterface $output): void
    {
        $lines = [
            '# Nexus for Laravel test backtest',
            '',
            sprintf('Nexus %s on %s, up to %d commits per project, newest first.', $this->version, ReportLayout::runtime(), $commits),
            '',
            ...ReportLayout::markdown($this->tables($projects), $this->lists($projects)),
            $this->caught($projects) ? self::CAUGHT : self::MISSED,
        ];
        $output->writeln(implode("\n", $lines), OutputInterface::OUTPUT_RAW);
    }

    /**
     * @param list<TestProjectResult> $projects
     *
     * @return list<ReportTable>
     */
    private function tables(array $projects): array
    {
        return [
            new ReportTable(self::BROKEN, self::BROKEN_COLUMNS, array_map(static fn(TestProjectResult $project): array => [
                $project->name,
                substr($project->head, 0, 10),
                (string) count($project->commits),
                (string) count($project->failed()),
                (string) $project->breaking(),
                (string) $project->broken(),
                (string) $project->brokenRun(),
                sprintf('%.3f', $project->recall()),
            ], $projects)),
            new ReportTable(self::SELECTED, self::SELECTED_COLUMNS, array_map(static fn(TestProjectResult $project): array => [
                $project->name,
                (string) (int) $project->percentile(static fn(TestCommitResult $commit): int => $commit->passed, 50),
                sprintf('%.1f%% / %.1f%%', 100 * $project->percentile(static fn(TestCommitResult $commit): float => $commit->runShare(), 50), 100 * $project->percentile(static fn(TestCommitResult $commit): float => $commit->runShare(), 90)),
                (string) $project->runningEveryTest(),
            ], $projects)),
        ];
    }

    /**
     * @param list<TestProjectResult> $projects
     */
    private function caught(array $projects): bool
    {
        return $projects !== [] && array_all($projects, static fn(TestProjectResult $project): bool => $project->runsBrokenTests());
    }

    /**
     * @param list<TestProjectResult> $projects
     *
     * @return array<string, list<string>> what the tables do not show, by title
     */
    private function lists(array $projects): array
    {
        $missed = [];
        $failures = [];

        foreach ($projects as $project) {
            foreach ($project->measured() as $commit) {
                $missed = [...$missed, ...array_map(static fn(string $test): string => ReportNotes::commit($project->name, $commit->commit, "missed {$test}"), $commit->missed)];
            }

            foreach ($project->failed() as $commit) {
                $failures[] = ReportNotes::commit($project->name, $commit->commit, (string) $commit->failure);
            }
        }

        return [
            'Missed' => $missed,
            'Failures' => $failures,
            'Shallow clones' => array_map(
                static fn(TestProjectResult $project): string => ReportNotes::shallow($project->name),
                array_values(array_filter($projects, static fn(TestProjectResult $project): bool => $project->shallow)),
            ),
        ];
    }

    /**
     * @param list<TestProjectResult> $projects
     */
    private function renderJson(array $projects, OutputInterface $output): void
    {
        $output->writeln(Json::encode([
            'nexus' => $this->version,
            'projects' => array_map(static fn(TestProjectResult $project): array => [
                'name' => $project->name,
                'head' => $project->head,
                'shallow' => $project->shallow,
                'commits' => array_map(static fn(TestCommitResult $commit): array => [
                    'commit' => $commit->commit,
                    'failure' => $commit->failure,
                    'passed' => $commit->passed,
                    'run' => $commit->run,
                    'run_every_test' => $commit->runsEveryTest,
                    'broken' => $commit->broken,
                    'missed' => $commit->missed,
                ], $project->commits),
            ], $projects),
        ]), OutputInterface::OUTPUT_RAW);
    }
}
