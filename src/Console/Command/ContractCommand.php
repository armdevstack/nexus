<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Analysis\Analyzer;
use Nexus\Api\ContractReader;
use Nexus\Console\Report\ContractReport;
use Nexus\Console\TerminalText;
use Nexus\Project\InvalidProject;
use Nexus\Project\ProjectLoader;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `contract` command: reads the migrations, the models and the API resources of the
 * project, never running its code, and prints the JSON each resource gives, field by field,
 * with why Nexus cannot tell more of it.
 */
#[AsCommand(name: 'contract', description: 'Print the JSON the API resources give, read from the source')]
final class ContractCommand extends Command
{
    /**
     * @param Analyzer $analyzer builds the part of the graph the contract reads, from the
     *                           source only
     * @param array<string, ContractReport> $reports keyed by the --format value that selects
     *                                               them
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly Analyzer $analyzer,
        private readonly ContractReader $contracts,
        private readonly array $reports,
    ) {
        parent::__construct();
    }

    /**
     * Takes the path of the project and --format. It takes no --php or --static: the contract
     * is read from the source only.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addPathTo($this);
        ProjectOptions::addFormatTo($this, array_keys($this->reports));
    }

    /**
     * Reads the contract and prints the report. Exits with 0; 1 when the project cannot be
     * read; 2 for an unknown --format. Errors go to standard error.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $report = ProjectOptions::report($input, $this->reports, $io);

        if ($report === null) {
            return self::INVALID;
        }

        try {
            $project = $this->loader->load(ProjectOptions::path($input));
        } catch (InvalidProject $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        $analysis = $this->analyzer->analyze($project);
        $report->render($analysis, $this->contracts->read($analysis), $io);

        return self::SUCCESS;
    }
}
