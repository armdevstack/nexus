<?php

declare(strict_types=1);

namespace Nexus\Graph;

/**
 * The nodes of a project and the edges between them: the collectors fill it during `analyze`,
 * the index stores it, and an impact analysis follows its edges.
 */
final class Graph
{
    /**
     * @var array<string, Node>
     */
    private array $nodes = [];

    /**
     * @var array<string, Edge>
     */
    private array $edges = [];

    /**
     * Adds the node, in place of one added before with the same id.
     */
    public function addNode(Node $node): void
    {
        $this->nodes[$node->id->value] = $node;
    }

    /**
     * Adds the edge between two nodes already added, in place of one added before with the
     * same source, kind and target.
     *
     * @throws DanglingEdge when the graph does not hold the source or the target
     */
    public function addEdge(Edge $edge): void
    {
        foreach ([$edge->source, $edge->target] as $end) {
            if (! $this->hasNode($end)) {
                throw DanglingEdge::missingNode($edge, $end);
            }
        }

        $this->edges[$edge->key()] = $edge;
    }

    /**
     * Whether a node with the id was added, so an edge can point at it.
     */
    public function hasNode(NodeId $id): bool
    {
        return isset($this->nodes[$id->value]);
    }

    /**
     * Finds a node by its id; null when the graph has no such node, such as a class that is not
     * a model.
     */
    public function node(NodeId $id): ?Node
    {
        return $this->nodes[$id->value] ?? null;
    }

    /**
     * @return list<Node> the nodes of the kind, or every node without one, sorted by id
     */
    public function nodes(?NodeKind $kind = null): array
    {
        $nodes = array_filter(
            $this->nodes,
            static fn(Node $node): bool => $kind === null || $node->kind === $kind,
        );
        ksort($nodes, SORT_STRING);

        return array_values($nodes);
    }

    /**
     * @return list<Edge> sorted by source, kind and target
     */
    public function edges(?EdgeKind $kind = null): array
    {
        $edges = array_values(array_filter(
            $this->edges,
            static fn(Edge $edge): bool => $kind === null || $edge->kind === $kind,
        ));
        usort($edges, self::compareEdges(...));

        return $edges;
    }

    /**
     * @return list<Edge> the edges that leave the node, only of the kind when one is given,
     *                    sorted by kind and target
     */
    public function edgesFrom(NodeId $source, ?EdgeKind $kind = null): array
    {
        return array_values(array_filter(
            $this->edges($kind),
            static fn(Edge $edge): bool => $edge->source->equals($source),
        ));
    }

    /**
     * @return list<Edge> the edges that arrive at the node, only of the kind when one is given,
     *                    sorted by source and kind
     */
    public function edgesTo(NodeId $target, ?EdgeKind $kind = null): array
    {
        return array_values(array_filter(
            $this->edges($kind),
            static fn(Edge $edge): bool => $edge->target->equals($target),
        ));
    }

    /**
     * How many nodes of the kind the graph holds, for the summary of a report.
     */
    public function countNodes(NodeKind $kind): int
    {
        return count($this->nodes($kind));
    }

    /**
     * How many edges of the kind the graph holds, such as the `references` edges a summary
     * shows as foreign keys.
     */
    public function countEdges(EdgeKind $kind): int
    {
        return count($this->edges($kind));
    }

    private static function compareEdges(Edge $left, Edge $right): int
    {
        return strcmp($left->sortKey(), $right->sortKey());
    }
}
