<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Analysis\Analyzer;
use Nexus\Console\Report\Report;
use Nexus\Console\TerminalText;
use Nexus\Index\Index;
use Nexus\Index\IndexFailed;
use Nexus\Project\InvalidProject;
use Nexus\Project\Project;
use Nexus\Project\ProjectLoader;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `analyze` command: builds the graph of a Laravel project, writes it to the SQLite index
 * (`.nexus/index.sqlite` in the project unless --index says otherwise) and prints a summary
 * or, with --format=json, the whole graph.
 */
#[AsCommand(name: 'analyze', description: 'Build the graph of a Laravel project and store it in the index')]
final class AnalyzeCommand extends Command
{
    private const string INDEX_FILE = 'index.sqlite';

    /**
     * @param array<string, Report> $reports keyed by the --format value that selects them
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly Analyzer $analyzer,
        private readonly Index $index,
        private readonly array $reports,
        private readonly string $version,
    ) {
        parent::__construct();
    }

    /**
     * Takes the path, --format, --php and --static that every project command takes, and
     * --index, where to write the index.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addTo($this, array_keys($this->reports));
        $this->addOption('index', null, InputOption::VALUE_REQUIRED, 'Where to write the index (default: <project>/' . Project::NEXUS_DIRECTORY . '/' . self::INDEX_FILE . ')');
    }

    /**
     * Analyses the project, writes the index and prints the report. Exits with 0 when the
     * analysis finished, diagnostics or not; 1 when the directory is not a Laravel project, the
     * --php binary is not executable, `.nexus` is a symbolic link or the index cannot be
     * written; 2 for an unknown --format. Errors go to standard error.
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
            $indexPath = $this->indexPath($input, $project);
            $result = ProjectOptions::analyzer($input, $this->analyzer)->analyze($project);
            $this->index->write($result->graph, $indexPath, $this->metadata($project));
        } catch (InvalidProject|IndexFailed $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        $report->render($result, $project->relativePath($indexPath), $io);

        return self::SUCCESS;
    }

    /**
     * @throws InvalidProject
     */
    private function indexPath(InputInterface $input, Project $project): string
    {
        $index = ProjectOptions::string($input, 'index');

        if ($index !== null) {
            return $index;
        }

        return $project->nexusPath(self::INDEX_FILE);
    }

    /**
     * @return array<string, string>
     */
    private function metadata(Project $project): array
    {
        return [
            'nexus_version' => $this->version,
            'project_root' => $project->root,
            'laravel_version' => $project->laravelVersion ?? 'unknown',
        ];
    }
}
