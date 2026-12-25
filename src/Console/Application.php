<?php

declare(strict_types=1);

namespace Nexus\Console;

use Nexus\Console\Command\AnalyzeCommand;
use Nexus\Console\Command\CheckCommand;
use Nexus\Console\Command\ContractChangesCommand;
use Nexus\Console\Command\ContractCommand;
use Nexus\Console\Command\CoverageCommand;
use Nexus\Console\Command\GraphCommand;
use Nexus\Console\Command\ImpactCommand;
use Nexus\Console\Command\McpCommand;
use Nexus\Console\Command\RulesCommand;
use Nexus\Console\Mcp\NexusTools;
use Nexus\Console\Report\CheckGithubReport;
use Nexus\Console\Report\CheckJsonReport;
use Nexus\Console\Report\CheckTextReport;
use Nexus\Console\Report\CheckWording;
use Nexus\Console\Report\ContractChangesGithubReport;
use Nexus\Console\Report\ContractChangesJsonReport;
use Nexus\Console\Report\ContractChangesTextReport;
use Nexus\Console\Report\ContractChangeWording;
use Nexus\Console\Report\ContractJsonReport;
use Nexus\Console\Report\ContractOpenApiReport;
use Nexus\Console\Report\ContractTextReport;
use Nexus\Console\Report\ContractTypeScriptReport;
use Nexus\Console\Report\GithubPaths;
use Nexus\Console\Report\GraphJsonReport;
use Nexus\Console\Report\GraphTextReport;
use Nexus\Console\Report\ImpactJsonReport;
use Nexus\Console\Report\ImpactMarkdownReport;
use Nexus\Console\Report\ImpactTextReport;
use Nexus\Console\Report\ImpactWording;
use Nexus\Console\Report\JsonReport;
use Nexus\Console\Report\RulesGithubReport;
use Nexus\Console\Report\RulesJsonReport;
use Nexus\Console\Report\RulesTextReport;
use Nexus\Console\Report\RulesWording;
use Nexus\Console\Report\TestSelectionText;
use Nexus\Console\Report\TextReport;
use Nexus\Graph\NodeSearch;
use Nexus\Impact\NamedChanges;
use Nexus\Rules\RuleChecker;
use Nexus\Services;
use Symfony\Component\Console\Application as SymfonyApplication;

/**
 * The `nexus` console application: the `analyze`, `impact` and `check` commands, each with a
 * text and a JSON report, and the `coverage` command, which writes the report of the tests
 * `impact` can read.
 */
final class Application extends SymfonyApplication
{
    public const string NAME = 'Nexus for Laravel';

    public const string VERSION = '0.1.1';

    /**
     * Registers the commands with their reports, built from the services given.
     */
    public function __construct(Services $services = new Services())
    {
        parent::__construct(self::NAME, self::VERSION);
        $wording = new ImpactWording();
        $checkWording = new CheckWording();
        $contractWording = new ContractChangeWording();
        $workingDirectory = getcwd();
        $githubPaths = new GithubPaths($workingDirectory === false ? '.' : $workingDirectory);

        $this->addCommand(new AnalyzeCommand(
            $services->projectLoader(),
            $services->analyzer(),
            $services->index(),
            ['text' => new TextReport(self::VERSION), 'json' => new JsonReport()],
            self::VERSION,
        ));
        $this->addCommand(new GraphCommand(
            $services->projectLoader(),
            $services->analyzer(),
            new NodeSearch(),
            ['text' => new GraphTextReport(self::VERSION), 'json' => new GraphJsonReport()],
        ));
        $this->addCommand(new ImpactCommand(
            $services->projectLoader(),
            $services->analyzer(),
            $services->impactAnalyzer(),
            new NamedChanges(new NodeSearch()),
            $services->coverageRecorder(),
            [
                'text' => new ImpactTextReport(self::VERSION, new TestSelectionText($wording), $wording),
                'json' => new ImpactJsonReport(),
                'markdown' => new ImpactMarkdownReport(self::VERSION, $wording),
            ],
        ));
        $this->addCommand(new CoverageCommand($services->projectLoader(), $services->testSuite(), $services->coverageRecorder()));
        $this->addCommand(new CheckCommand(
            $services->projectLoader(),
            $services->checkAnalyzer(),
            $services->checker(),
            $services->settingsFile(),
            $services->baselineFile(),
            [
                'text' => new CheckTextReport(self::VERSION, $checkWording),
                'json' => new CheckJsonReport(),
                'github' => new CheckGithubReport($githubPaths, $checkWording),
            ],
        ));
        $this->addCommand(new ContractCommand(
            $services->projectLoader(),
            $services->checkAnalyzer(),
            $services->contractReader(),
            ['text' => new ContractTextReport(self::VERSION), 'json' => new ContractJsonReport(), 'openapi' => new ContractOpenApiReport(self::VERSION), 'typescript' => new ContractTypeScriptReport(self::VERSION)],
        ));
        $this->addCommand(new ContractChangesCommand(
            $services->projectLoader(),
            $services->checkAnalyzer(),
            $services->baseRevision(),
            $services->contractComparisons(),
            [
                'text' => new ContractChangesTextReport(self::VERSION, $contractWording),
                'json' => new ContractChangesJsonReport(),
                'github' => new ContractChangesGithubReport($githubPaths, $contractWording),
            ],
        ));
        $rulesWording = new RulesWording();
        $this->addCommand(new RulesCommand(
            $services->projectLoader(),
            $services->analyzer(),
            $services->rulesFile(),
            new RuleChecker(),
            $services->middlewareAliases(),
            ['text' => new RulesTextReport(self::VERSION, $rulesWording), 'json' => new RulesJsonReport(), 'github' => new RulesGithubReport($githubPaths, $rulesWording)],
        ));
        $this->addCommand(new McpCommand($services->projectLoader(), new NexusTools(), self::VERSION));
    }
}
