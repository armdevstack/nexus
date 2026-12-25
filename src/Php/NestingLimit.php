<?php

declare(strict_types=1);

namespace Nexus\Php;

use Override;
use PhpParser\Node;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Stops a traversal at the first node nested deeper than real code goes. Real code nests a
 * few dozen levels, generated code a few hundred; a file tens of thousands of levels deep is
 * hostile, and PHP would crash freeing its tree the usual way ({@see SyntaxTreeRelease}).
 */
final class NestingLimit extends NodeVisitorAbstract
{
    public const int MAX_DEPTH = 5_000;

    private int $depth = 0;

    private ?int $exceededAt = null;

    /**
     * Starts the count afresh for a new traversal.
     *
     * @param array<Node> $nodes
     */
    #[Override]
    public function beforeTraverse(array $nodes): null
    {
        $this->depth = 0;
        $this->exceededAt = null;

        return null;
    }

    /**
     * Counts one level deeper, and stops the traversal at the first node past
     * {@see self::MAX_DEPTH}, keeping its line.
     */
    #[Override]
    public function enterNode(Node $node): ?int
    {
        if (++$this->depth > self::MAX_DEPTH) {
            $this->exceededAt = $node->getStartLine();

            return NodeVisitor::STOP_TRAVERSAL;
        }

        return null;
    }

    /**
     * Counts one level back up.
     */
    #[Override]
    public function leaveNode(Node $node): null
    {
        $this->depth--;

        return null;
    }

    /**
     * @return int|null the line of the first node past the limit in the last traversal
     */
    public function exceededAt(): ?int
    {
        return $this->exceededAt;
    }
}
