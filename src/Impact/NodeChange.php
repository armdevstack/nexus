<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\NodeId;
use Nexus\Graph\SourceLocation;

/**
 * A change in the file of a graph node, such as a migration.
 */
final readonly class NodeChange
{
    /**
     * @param SourceLocation $location the first changed line
     */
    public function __construct(
        public NodeId $node,
        public SourceLocation $location,
    ) {}
}
