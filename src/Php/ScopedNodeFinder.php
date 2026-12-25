<?php

declare(strict_types=1);

namespace Nexus\Php;

use Closure;
use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\FunctionLike;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;

/**
 * Finds the nodes of a file a matcher accepts, each with the scope of the code it is in: the
 * function, method or closure around it, or the top of the file. A closure and an arrow
 * function see the scope around them; a function or a method does not.
 */
final class ScopedNodeFinder extends NodeVisitorAbstract
{
    /**
     * @var list<FunctionScope> the scopes of the functions around the node being walked, the
     *                          nearest last
     */
    private array $outer = [];

    private FunctionScope $current;

    /**
     * @var list<ScopedNode>
     */
    private array $found = [];

    /**
     * @param array<Node> $statements the statements of the file
     * @param Closure(Node): bool $matches the matcher: whether to keep the node
     */
    private function __construct(
        array $statements,
        private readonly Closure $matches,
    ) {
        $this->current = FunctionScope::ofFile($statements);
    }

    /**
     * The nodes of the file the matcher accepts, in source order, each with its scope.
     *
     * @param array<Node> $statements the statements of the file
     * @param Closure(Node): bool $matches the matcher: whether to keep the node
     *
     * @return list<ScopedNode>
     */
    public static function find(array $statements, Closure $matches): array
    {
        $finder = new self($statements, $matches);
        new NodeTraverser($finder)->traverse($statements);

        return $finder->found;
    }

    /**
     * Enters the scope of a function, keeps a node the matcher accepts with the scope it is in.
     */
    #[Override]
    public function enterNode(Node $node): null
    {
        if (($this->matches)($node)) {
            $this->found[] = new ScopedNode($node, $this->current);
        }

        if ($node instanceof FunctionLike) {
            $this->outer[] = $this->current;
            $this->current = FunctionScope::of($node, $node instanceof Node\Expr\Closure || $node instanceof ArrowFunction ? $this->current : null);
        }

        return null;
    }

    /**
     * Leaves the scope of a function.
     */
    #[Override]
    public function leaveNode(Node $node): null
    {
        if ($node instanceof FunctionLike) {
            $this->current = array_pop($this->outer) ?? $this->current;
        }

        return null;
    }
}
