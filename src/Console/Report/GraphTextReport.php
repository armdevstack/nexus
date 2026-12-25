<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Console\TerminalText;
use Nexus\Graph\Edge;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Override;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * What the graph command found for people: the nodes of a search in a table, or one node with
 * its attributes and its edges in both directions.
 */
final readonly class GraphTextReport implements GraphReport
{
    /**
     * Built from the version of Nexus the title shows.
     */
    public function __construct(
        private string $version,
    ) {}

    /**
     * Prints the nodes found, each with its kind and where the source declares it, and how
     * many there are.
     */
    #[Override]
    public function found(AnalysisResult $analysis, array $nodes, SymfonyStyle $io): void
    {
        $this->open($analysis, $io);

        if ($nodes !== []) {
            $io->table(['Kind', 'Node', 'Location'], array_map(
                static fn(Node $node): array => [$node->kind->value, TerminalText::escape($node->label), TerminalText::escape((string) $node->location)],
                $nodes,
            ));
        }

        $count = count($nodes);
        $count === 0
            ? $io->warning('No node of the graph matches.')
            : $io->success(sprintf('%d %s. Show one with --node=<kind>:<node>.', $count, $count === 1 ? 'node' : 'nodes'));
    }

    /**
     * Prints the node, its attributes, then the edges that leave it and those that arrive at
     * it, each with the node at its other end, its confidence and the line that states it.
     */
    #[Override]
    public function shown(AnalysisResult $analysis, Node $node, array $from, array $to, SymfonyStyle $io): void
    {
        $this->open($analysis, $io);
        $io->definitionList(
            ['Node' => TerminalText::escape($node->id->value)],
            ['Location' => TerminalText::escape($node->location === null ? 'unknown' : (string) $node->location)],
            ...array_map(
                static fn(string $name, bool|int|float|string|array|null $value): array => [TerminalText::escape($name) => TerminalText::escape(self::attribute($value))],
                array_keys($node->attributes),
                array_values($node->attributes),
            ),
        );
        $this->edges('From it', $from, static fn(Edge $edge): NodeId => $edge->target, $io);
        $this->edges('To it', $to, static fn(Edge $edge): NodeId => $edge->source, $io);
        $io->success(sprintf('%s has %d %s from it and %d to it.', $node->id->value, count($from), count($from) === 1 ? 'edge' : 'edges', count($to)));
    }

    /**
     * The title, and the warnings of the analysis, which limit what the graph holds.
     */
    private function open(AnalysisResult $analysis, SymfonyStyle $io): void
    {
        $io->title("Nexus for Laravel {$this->version}");

        foreach (AnalysisWarnings::lines($analysis->diagnostics) as $warning) {
            $io->warning($warning);
        }
    }

    /**
     * An attribute as text: a list by its items, a flag as yes or no, nothing as a dash.
     *
     * @param bool|int|float|string|list<string>|null $value
     */
    private static function attribute(bool|int|float|string|array|null $value): string
    {
        return match (true) {
            is_array($value) => $value === [] ? '-' : implode(', ', $value),
            is_bool($value) => $value ? 'yes' : 'no',
            $value === null => '-',
            default => (string) $value,
        };
    }

    /**
     * @param list<Edge> $edges
     * @param callable(Edge): NodeId $other the node at the other end of an edge
     */
    private function edges(string $title, array $edges, callable $other, SymfonyStyle $io): void
    {
        if ($edges === []) {
            return;
        }

        $io->section($title);
        $io->table(['Edge', 'Node', 'Confidence', 'Evidence'], array_map(
            static fn(Edge $edge): array => [$edge->kind->value, TerminalText::escape($other($edge)->value), $edge->confidence->value, TerminalText::escape((string) $edge->evidence)],
            $edges,
        ));
    }
}
