<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Graph\Edge;
use Nexus\Graph\Node;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * One output format of the graph command, chosen with --format.
 */
interface GraphReport
{
    /**
     * Prints the nodes a search found in this format on standard output.
     *
     * @param list<Node> $nodes
     */
    public function found(AnalysisResult $analysis, array $nodes, SymfonyStyle $io): void;

    /**
     * Prints one node with the edges that leave it and the edges that arrive at it in this
     * format on standard output.
     *
     * @param list<Edge> $from the edges that leave the node
     * @param list<Edge> $to the edges that arrive at it
     */
    public function shown(AnalysisResult $analysis, Node $node, array $from, array $to, SymfonyStyle $io): void;
}
