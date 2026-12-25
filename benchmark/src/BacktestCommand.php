<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Console\Report\Json;
use Nexus\Console\TerminalText;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `backtest` command: replays the recent commits of each clone it is given, checks how
 * Nexus placed every one against the oracle, and prints the placement and impact tables as
 * text, JSON or Markdown. It exits with 0 only when every commit was measured and agreed.
 */
#[AsCommand(name: 'backtest', description: 'Replay the history of Laravel projects and check how Nexus places each commit')]
final class BacktestCommand extends Command implements SignalableCommandInterface
{
    private const array FORMATS = ['text', 'json', 'markdown'];

    private const string PLACEMENT = 'Placement: Nexus against the oracle';

    private const array PLACEMENT_COLUMNS = ['Project', 'Head', 'Commits', 'Failed', 'Methods', 'Precision', 'Recall', 'Bodies', 'Precision', 'Recall'];

    private const string IMPACT = 'Impact per commit';

    private const array IMPACT_COLUMNS = ['Project', 'PHP files', 'Cosmetic', 'Not traced: tests / views / translations / routes, config / other', 'Actions hit (p50 / p90)', 'Of', 'Time (p50 / p95)', 'Memory'];

    private const string AGREED = 'Nexus placed every commit as the oracle did.';

    private const string DISAGREED = 'Nexus and the oracle disagree, or a commit could not be measured.';

    /**
     * Built from the backtest it runs and the version of Nexus its reports name.
     *
     * @param Interruption $interruption the signals that stop the replay
     */
    public function __construct(
        private readonly Backtest $backtest,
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
     * The first signal lets the commit being measured finish and then stops the replay; a
     * second one exits at once with 128 plus the signal number.
     */
    #[Override]
    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        return $this->interruption->receive($signal);
    }

    /**
     * Takes the clones to replay; --commits caps the commits replayed in each, --ref names the
     * commit to start from and --format picks text, JSON or Markdown.
     */
    #[Override]
    protected function configure(): void
    {
        $this
            ->addArgument('clones', InputArgument::REQUIRED | InputArgument::IS_ARRAY, 'Git clones of Laravel projects')
            ->addOption('commits', null, InputOption::VALUE_REQUIRED, 'How many commits to replay in each project, newest first', '100')
            ->addOption('ref', null, InputOption::VALUE_REQUIRED, 'The commit to start from', 'HEAD')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: ' . implode(', ', self::FORMATS), 'text');
    }

    /**
     * Replays the clones in turn, writing a mark per commit to standard error (`.` agreed, `D`
     * disagreed, `F` failed), then prints the report on standard output. Exits with 0 when
     * every commit was measured and agreed, 1 when a commit failed or disagreed or a clone
     * cannot be replayed, 2 for an invalid option, and 128 plus the signal number when
     * stopped.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $errors = $io->getErrorStyle();
        $format = $input->getOption('format');
        $commits = filter_var($input->getOption('commits'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $ref = $input->getOption('ref');
        $clones = $input->getArgument('clones');
        $clones = is_array($clones) ? array_filter($clones, is_string(...)) : [];

        if (! in_array($format, self::FORMATS, true) || $commits === false || ! is_string($ref)) {
            $errors->error('The --format option must be text, json or markdown, and --commits a whole number above 0.');

            return self::INVALID;
        }

        $projects = [];

        try {
            foreach ($clones as $clone) {
                $errors->write(TerminalText::escape(basename($clone)) . ' ');
                $projects[] = $this->backtest->run($clone, $ref, $commits, function (CommitResult $commit) use ($errors): bool {
                    $errors->write($commit->failure !== null ? 'F' : ($commit->agrees() ? '.' : 'D'));

                    return $this->interruption->exitCode() === null;
                });
                $errors->writeln('');

                if ($this->interruption->exitCode() !== null) {
                    $errors->warning('Stopped. The report covers the commits measured so far.');

                    break;
                }
            }
        } catch (BacktestFailed $failure) {
            $errors->writeln('');
            $errors->error(TerminalText::visible($failure->getMessage()));

            return self::FAILURE;
        }

        match ($format) {
            'json' => $this->renderJson($projects, $output),
            'markdown' => $this->renderMarkdown($projects, $commits, $output),
            default => $this->renderText($projects, $io),
        };

        return $this->interruption->exitCode() ?? ($this->agree($projects) ? self::SUCCESS : self::FAILURE);
    }

    /**
     * @param list<ProjectResult> $projects
     */
    private function renderText(array $projects, SymfonyStyle $io): void
    {
        $io->title("Nexus for Laravel {$this->version} backtest");
        ReportLayout::text($io, $this->tables($projects), $this->lists($projects));
        $this->agree($projects) ? $io->success(self::AGREED) : $io->warning(self::DISAGREED);
    }

    /**
     * @param list<ProjectResult> $projects
     */
    private function renderMarkdown(array $projects, int $commits, OutputInterface $output): void
    {
        $lines = [
            '# Nexus for Laravel backtest',
            '',
            sprintf('Nexus %s on %s, up to %d commits per project, newest first.', $this->version, ReportLayout::runtime(), $commits),
            '',
            ...ReportLayout::markdown($this->tables($projects), $this->lists($projects)),
            $this->agree($projects) ? self::AGREED : self::DISAGREED,
        ];
        $output->writeln(implode("\n", $lines), OutputInterface::OUTPUT_RAW);
    }

    /**
     * @param list<ProjectResult> $projects
     *
     * @return list<ReportTable>
     */
    private function tables(array $projects): array
    {
        return [
            new ReportTable(self::PLACEMENT, self::PLACEMENT_COLUMNS, $this->placementRows($projects)),
            new ReportTable(self::IMPACT, self::IMPACT_COLUMNS, $this->impactRows($projects)),
        ];
    }

    /**
     * @param list<ProjectResult> $projects
     *
     * @return list<list<string>>
     */
    private function placementRows(array $projects): array
    {
        return array_map(static fn(ProjectResult $project): array => [
            $project->name,
            substr($project->head, 0, 10),
            (string) count($project->commits),
            (string) count($project->failed()),
            (string) $project->methods()->both,
            sprintf('%.3f', $project->methods()->precision()),
            sprintf('%.3f', $project->methods()->recall()),
            (string) $project->bodies()->both,
            sprintf('%.3f', $project->bodies()->precision()),
            sprintf('%.3f', $project->bodies()->recall()),
        ], $projects);
    }

    /**
     * @param list<ProjectResult> $projects
     *
     * @return list<list<string>>
     */
    private function impactRows(array $projects): array
    {
        return array_map(static function (ProjectResult $project): array {
            $sum = static fn(callable $value): int => array_sum(array_map($value, $project->measured()));

            return [
                $project->name,
                (string) $sum(static fn(CommitResult $commit): int => $commit->phpFiles),
                sprintf('%.1f%%', 100 * $project->share(static fn(CommitResult $commit): int => $commit->cosmetic, static fn(CommitResult $commit): int => $commit->phpFiles)),
                implode(' / ', array_map(
                    static fn(UntracedArea $area): int => $sum(static fn(CommitResult $commit): int => $commit->notTraced($area)),
                    UntracedArea::cases(),
                )),
                sprintf('%d / %d', $project->percentile(static fn(CommitResult $commit): int => $commit->affectedActions, 50), $project->percentile(static fn(CommitResult $commit): int => $commit->affectedActions, 90)),
                (string) (int) $project->percentile(static fn(CommitResult $commit): int => $commit->actions, 50),
                sprintf('%.2f / %.2f s', $project->percentile(static fn(CommitResult $commit): float => $commit->seconds, 50), $project->percentile(static fn(CommitResult $commit): float => $commit->seconds, 95)),
                sprintf('%d MB', intdiv($project->peakMemoryBytes, 1024 * 1024)),
            ];
        }, $projects);
    }

    /**
     * @param list<ProjectResult> $projects
     */
    private function agree(array $projects): bool
    {
        return $projects !== [] && array_all($projects, static fn(ProjectResult $project): bool => $project->agrees());
    }

    /**
     * @param list<ProjectResult> $projects
     *
     * @return array<string, list<string>> what the tables do not show, by title
     */
    private function lists(array $projects): array
    {
        return [
            'Disagreements' => $this->disagreements($projects),
            'Failures' => $this->failures($projects),
            'Shallow clones' => array_map(
                static fn(ProjectResult $project): string => ReportNotes::shallow($project->name),
                array_values(array_filter($projects, static fn(ProjectResult $project): bool => $project->shallow)),
            ),
        ];
    }

    /**
     * @param list<ProjectResult> $projects
     *
     * @return list<string>
     */
    private function disagreements(array $projects): array
    {
        $items = [];

        foreach ($projects as $project) {
            foreach ($project->measured() as $commit) {
                $items = [...$items, ...array_map(static fn(string $disagreement): string => ReportNotes::commit($project->name, $commit->commit, $disagreement), $commit->disagreements())];
            }
        }

        return $items;
    }

    /**
     * @param list<ProjectResult> $projects
     *
     * @return list<string>
     */
    private function failures(array $projects): array
    {
        $items = [];

        foreach ($projects as $project) {
            foreach ($project->failed() as $commit) {
                $items[] = ReportNotes::commit($project->name, $commit->commit, (string) $commit->failure);
            }
        }

        return $items;
    }

    /**
     * @param list<ProjectResult> $projects
     */
    private function renderJson(array $projects, OutputInterface $output): void
    {
        $output->writeln(Json::encode([
            'nexus' => $this->version,
            'projects' => array_map(static fn(ProjectResult $project): array => [
                'name' => $project->name,
                'head' => $project->head,
                'peak_memory_bytes' => $project->peakMemoryBytes,
                'shallow' => $project->shallow,
                'commits' => array_map(static fn(CommitResult $commit): array => [
                    'commit' => $commit->commit,
                    'failure' => $commit->failure,
                    'php_files' => $commit->phpFiles,
                    'code_changes' => $commit->codeChanges,
                    'cosmetic' => $commit->cosmetic,
                    'not_traced' => $commit->notTraced,
                    'affected_actions' => $commit->affectedActions,
                    'certain_actions' => $commit->certainActions,
                    'actions' => $commit->actions,
                    'seconds' => round($commit->seconds, 3),
                    'methods' => ['both' => $commit->methods->both, 'only_nexus' => $commit->methods->onlyNexus, 'only_oracle' => $commit->methods->onlyOracle],
                    'bodies' => ['both' => $commit->bodies->both, 'only_nexus' => $commit->bodies->onlyNexus, 'only_oracle' => $commit->bodies->onlyOracle],
                ], $project->commits),
            ], $projects),
        ]), OutputInterface::OUTPUT_RAW);
    }
}
