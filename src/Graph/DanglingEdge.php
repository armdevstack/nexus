<?php

declare(strict_types=1);

namespace Nexus\Graph;

use Nexus\NexusException;

/**
 * An edge whose source or target is not a node of the graph: a collector adds both nodes
 * first, and an index that holds such an edge is corrupted.
 */
final class DanglingEdge extends NexusException
{
    /**
     * @param NodeId $missing the end of the edge the graph does not hold
     */
    public static function missingNode(Edge $edge, NodeId $missing): self
    {
        return new self("Edge {$edge->key()} points to unknown node {$missing}.");
    }
}
