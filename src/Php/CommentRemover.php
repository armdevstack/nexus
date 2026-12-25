<?php

declare(strict_types=1);

namespace Nexus\Php;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Nop;
use PhpParser\NodeVisitor;
use PhpParser\NodeVisitorAbstract;

/**
 * Takes the comments off every node, and the empty statements php-parser keeps a comment
 * that closes a block in, so printed code shows only what runs.
 */
final class CommentRemover extends NodeVisitorAbstract
{
    /**
     * Clears the comments of the node, its doc comment included.
     */
    #[Override]
    public function enterNode(Node $node): null
    {
        $node->setAttribute('comments', []);

        return null;
    }

    /**
     * Removes an empty statement: a stray `;`, or one php-parser keeps a comment in.
     */
    #[Override]
    public function leaveNode(Node $node): ?int
    {
        return $node instanceof Nop ? NodeVisitor::REMOVE_NODE : null;
    }
}
