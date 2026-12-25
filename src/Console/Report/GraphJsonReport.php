<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Graph\Node;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * What the graph command found as JSON, the nodes and edges written as the JSON of `analyze`
 * writes them, with the warnings of the analysis, which limit what the graph holds.
 */
final readonly class GraphJsonReport implements GraphReport
{
    /**
     * Prints the nodes found under `nodes`.
     */
    #[Override]
    public function found(AnalysisResult $analysis, array $nodes, SymfonyStyle $io): void
    {
        $io->writeln(Json::encode([
            'warnings' => AnalysisWarnings::lines($analysis->diagnostics),
            'nodes' => array_map(Json::node(...), $nodes),
        ]), OutputInterface::OUTPUT_RAW);
    }

    /**
     * Prints the node under `node`, the edges that leave it under `edges_from` and those that
     * arrive at it under `edges_to`.
     */
    #[Override]
    public function shown(AnalysisResult $analysis, Node $node, array $from, array $to, SymfonyStyle $io): void
    {
        $io->writeln(Json::encode([
            'warnings' => AnalysisWarnings::lines($analysis->diagnostics),
            'node' => Json::node($node),
            'edges_from' => array_map(Json::edge(...), $from),
            'edges_to' => array_map(Json::edge(...), $to),
        ]), OutputInterface::OUTPUT_RAW);
    }
}
