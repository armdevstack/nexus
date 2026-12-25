<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Analysis\Analyzer;
use Nexus\Check\InvalidSettings;
use Nexus\Check\SettingsFile;
use Nexus\Console\Report\AnalysisWarnings;
use Nexus\Console\Report\RulesReport;
use Nexus\Console\TerminalText;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\MiddlewareAliases;
use Nexus\Project\InvalidProject;
use Nexus\Project\ProjectLoader;
use Nexus\Rules\RuleChecker;
use Nexus\Rules\RulesFile;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `rules` command: builds the graph as `analyze` does, without writing the index, and
 * holds the routes against the rules the project sets in `nexus.json`, such as "a route that
 * writes users has a `can` middleware".
 */
#[AsCommand(name: 'rules', description: 'Hold the routes of a Laravel project against the rules it sets in nexus.json')]
final class RulesCommand extends Command
{
    /**
     * @param RulesFile $rules reads the rules of the project
     * @param MiddlewareAliases $aliases reads the aliases of its middleware, which rules name
     *                                   them by
     * @param array<string, RulesReport> $reports keyed by the --format value that selects them
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly Analyzer $analyzer,
        private readonly RulesFile $rules,
        private readonly RuleChecker $checker,
        private readonly MiddlewareAliases $aliases,
        private readonly array $reports,
    ) {
        parent::__construct();
    }

    /**
     * Takes the path of the project, --php and --format. It takes no --static: the rules are
     * about routes, which the project lists itself.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addProjectTo($this);
        ProjectOptions::addFormatTo($this, array_keys($this->reports));
    }

    /**
     * Checks the rules and prints the report. Exits with 0 when every route keeps every rule;
     * 1 when a route breaks one, when the project or its settings cannot be read, when it
     * sets no rules, or when no route was collected to hold them against; 2 for an unknown
     * --format. Errors go to standard error.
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
            $project = ProjectOptions::project($input, $this->loader);
            $rules = $this->rules->read($project);
        } catch (InvalidProject|InvalidSettings $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        if ($rules === []) {
            $io->getErrorStyle()->error('The project sets no rules: give them under "rules" in ' . SettingsFile::NAME . ' at its root.');

            return self::FAILURE;
        }

        $analysis = $this->analyzer->analyze($project);

        if ($analysis->graph->countNodes(NodeKind::Route) === 0) {
            $io->getErrorStyle()->error(TerminalText::visible(implode(' ', [
                'No route was collected, so there is nothing to hold the rules against.',
                ...AnalysisWarnings::lines($analysis->diagnostics),
            ])));

            return self::FAILURE;
        }

        $result = $this->checker->check($analysis->graph, $rules, $this->aliases->read($analysis->classes, $project));
        $report->render($analysis, $result, $io);

        return $result->violations === [] ? self::SUCCESS : self::FAILURE;
    }
}
