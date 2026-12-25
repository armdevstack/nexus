<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The analysis as JSON: the project, the summary, and every diagnostic, node and edge. The same
 * project gives the same JSON byte for byte, so it can be diffed and committed.
 */
final readonly class JsonReport implements Report
{
    /**
     * Prints the whole graph as one JSON document, which leaves out where the index was
     * written.
     */
    #[Override]
    public function render(AnalysisResult $result, string $indexPath, SymfonyStyle $io): void
    {
        $report = [
            'project' => $result->project->root,
            'laravel' => $result->project->laravelVersion,
            'summary' => $result->summary()->toArray(),
            'diagnostics' => array_map(Json::diagnostic(...), $result->diagnostics),
            'nodes' => array_map(Json::node(...), $result->graph->nodes()),
            'edges' => array_map(Json::edge(...), $result->graph->edges()),
        ];

        $io->writeln(Json::encode($report), OutputInterface::OUTPUT_RAW);
    }
}
