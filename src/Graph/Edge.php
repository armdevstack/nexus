<?php

declare(strict_types=1);

namespace Nexus\Graph;

/**
 * A relation between two nodes of the graph, with how sure Nexus is of it and the line of
 * code that states it.
 */
final readonly class Edge
{
    /**
     * @param SourceLocation|null $evidence the line that states the relation, when one does
     */
    public function __construct(
        public NodeId $source,
        public NodeId $target,
        public EdgeKind $kind,
        public Confidence $confidence,
        public ?SourceLocation $evidence = null,
    ) {}

    /**
     * Identifies the edge within a graph, which holds one edge per source, kind and target.
     */
    public function key(): string
    {
        return "{$this->source}|{$this->kind->value}|{$this->target}";
    }

    /**
     * Orders the edges of a graph by source, then kind, then target, as the index reads them
     * back: the NUL byte between the parts sorts before any character of an id, so the edges of
     * `table:post` come before those of `table:posts`.
     */
    public function sortKey(): string
    {
        return implode("\0", [$this->source->value, $this->kind->value, $this->target->value]);
    }
}
