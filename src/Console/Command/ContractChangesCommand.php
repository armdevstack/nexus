<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Analysis\AnalysisResult;
use Nexus\Analysis\Analyzer;
use Nexus\Api\ContractComparison;
use Nexus\Api\ContractComparisons;
use Nexus\Console\Report\ContractChangesReport;
use Nexus\Console\TerminalText;
use Nexus\Project\BaseRevision;
use Nexus\Project\DirectoryFailed;
use Nexus\Project\GitFailed;
use Nexus\Project\InvalidProject;
use Nexus\Project\ProjectLoader;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `contract:changes` command: compares the JSON each API resource gives with the JSON it
 * gave at the merge base of a base revision and HEAD, both read from the source only, and
 * lists what changed, failing when a change breaks a client of the contract at the base.
 */
#[AsCommand(name: 'contract:changes', description: 'List the changes to the JSON of the API resources since a base revision')]
final class ContractChangesCommand extends Command
{
    /**
     * @param Analyzer $analyzer builds the part of the graph the contract reads, from the
     *                           source only, of the project and of its base alike
     * @param BaseRevision $revision lends the files of the project at the base
     * @param array<string, ContractChangesReport> $reports keyed by the --format value that
     *                                                      selects them
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly Analyzer $analyzer,
        private readonly BaseRevision $revision,
        private readonly ContractComparisons $comparisons,
        private readonly array $reports,
    ) {
        parent::__construct();
    }

    /**
     * Takes the path of the project, --base and --format. It takes no --php or --static: the
     * contracts are read from the source only.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addPathTo($this);
        ProjectOptions::addFormatTo($this, array_keys($this->reports));
        $this->addOption('base', null, InputOption::VALUE_REQUIRED, 'The branch, tag or commit to compare the contract with, for example main');
    }

    /**
     * Compares the contracts and prints the changes. Exits with 0 when none breaks a client;
     * 1 when one does, or when the project or its base cannot be read; 2 for an unknown
     * --format or no --base. Errors go to standard error.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $report = ProjectOptions::report($input, $this->reports, $io);
        $base = ProjectOptions::string($input, 'base');

        if ($report === null) {
            return self::INVALID;
        }

        if ($base === null || $base === '') {
            $io->getErrorStyle()->error('Name the revision to compare the contract with in --base, for example --base=main.');

            return self::INVALID;
        }

        try {
            $project = $this->loader->load(ProjectOptions::path($input));
        } catch (InvalidProject $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        $analysis = $this->analyzer->analyze($project);

        try {
            $comparison = $this->revision->with($project, $base, fn(string $root, string $commit): ContractComparison => $this->compare($analysis, $root, $base, $commit));
        } catch (GitFailed|DirectoryFailed|InvalidProject $exception) {
            $io->getErrorStyle()->error(TerminalText::visible("The contract at {$base} cannot be read: {$exception->getMessage()}"));

            return self::FAILURE;
        }

        $report->render($comparison, $io);

        return $comparison->breaking() === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * Analyses the files of the base, with the PHP the project names, and compares.
     *
     * @param string $root the directory the files of the base commit are in
     *
     * @throws InvalidProject when they are not those of a Laravel project
     */
    private function compare(AnalysisResult $analysis, string $root, string $base, string $commit): ContractComparison
    {
        $baseAnalysis = $this->analyzer->analyze($this->loader->load($root, $analysis->project->phpBinary));

        return $this->comparisons->compare($analysis, $baseAnalysis, $base, $commit);
    }
}
