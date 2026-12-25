<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Analysis\Analyzer;
use Nexus\Console\Report\ImpactReport;
use Nexus\Console\TerminalText;
use Nexus\Coverage\CoverageRecorder;
use Nexus\Coverage\UnreadableCoverage;
use Nexus\Impact\ChangesUnavailable;
use Nexus\Impact\ImpactAnalyzer;
use Nexus\Impact\NamedChanges;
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
 * The `impact` command: analyses the project as `analyze` does, without writing the index,
 * finds what changed since --base, or takes the changes --of names before they are made, and
 * prints the routes, actions, models, tables and migrations the change can affect, and the
 * tests to run when there is a coverage report: the one --coverage names, or else the one
 * `nexus coverage` wrote.
 */
#[AsCommand(name: 'impact', description: 'Show the routes, actions, models and tables that the changes since a base revision, or a change not made yet, can affect')]
final class ImpactCommand extends Command
{
    /**
     * @param NamedChanges $named places the changes --of names
     * @param CoverageRecorder $coverage knows where `nexus coverage` keeps its report
     * @param array<string, ImpactReport> $reports keyed by the --format value that selects them
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly Analyzer $analyzer,
        private readonly ImpactAnalyzer $impact,
        private readonly NamedChanges $named,
        private readonly CoverageRecorder $coverage,
        private readonly array $reports,
    ) {
        parent::__construct();
    }

    /**
     * Takes the path, --format, --php and --static that every project command takes, --base,
     * the revision the changes are measured from, or --of, the changes not made yet, and
     * --coverage, the directory of a coverage report.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addTo($this, array_keys($this->reports));
        $this->addOption('base', null, InputOption::VALUE_REQUIRED, 'The branch, tag or commit the changes are measured from, for example main');
        $this->addOption('of', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Instead of --base, a change not made yet: a method (Class::method), a class, or a node of the graph such as table:posts; give it once for each');
        $this->addOption('coverage', null, InputOption::VALUE_REQUIRED, 'A coverage report of the tests (phpunit --coverage-xml=<directory>), to list the tests that ran the changed code (default: .nexus/coverage, when nexus coverage wrote it)');
    }

    /**
     * Measures the impact and prints the report. Exits with 0 when the impact was measured; 1
     * when the project, the changes since the base, a change --of names or the coverage report
     * cannot be read; 2 for an unknown --format, neither or both of --base and --of, or an
     * empty --coverage. Errors go to standard error.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $report = ProjectOptions::report($input, $this->reports, $io);
        $base = ProjectOptions::string($input, 'base');
        $coverage = ProjectOptions::string($input, 'coverage');
        $named = array_values(array_filter((array) $input->getOption('of'), static fn(mixed $name): bool => is_string($name) && $name !== ''));

        if ($report === null) {
            return self::INVALID;
        }

        if (($base === null || $base === '') === ($named === [])) {
            $io->getErrorStyle()->error('Name the revision to measure the changes from with --base, for example --base=main, or the changes not made yet with --of, for example --of=App\\Models\\Post::publish; not both.');

            return self::INVALID;
        }

        if ($coverage === '') {
            $io->getErrorStyle()->error('Name the directory of the coverage report with --coverage, for example --coverage=build/coverage-xml.');

            return self::INVALID;
        }

        try {
            $project = ProjectOptions::project($input, $this->loader);
            $coverage ??= $this->coverage->lastReport($project);
            $analysis = ProjectOptions::analyzer($input, $this->analyzer)->analyze($project);
            $result = $base === null || $base === ''
                ? $this->impact->of($analysis, $this->named->of($analysis, $named), $coverage)
                : $this->impact->analyze($analysis, $base, $coverage);
        } catch (InvalidProject|ChangesUnavailable|UnreadableCoverage $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        $report->render($result, $io);

        return self::SUCCESS;
    }
}
