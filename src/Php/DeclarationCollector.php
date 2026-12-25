<?php

declare(strict_types=1);

namespace Nexus\Php;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeVisitorAbstract;

/**
 * Collects the classes, traits, interfaces and enums a traversal passes that have a name. It
 * runs after the visitor that resolves names, in the same traversal, so each declaration
 * already has its namespaced name.
 */
final class DeclarationCollector extends NodeVisitorAbstract
{
    /**
     * @var list<ClassLike>
     */
    private array $declarations = [];

    /**
     * Starts the collection afresh for a new traversal.
     *
     * @param array<Node> $nodes
     */
    #[Override]
    public function beforeTraverse(array $nodes): null
    {
        $this->declarations = [];

        return null;
    }

    /**
     * Keeps a declaration with a name, wherever the code holds it; an anonymous class has no
     * name to be found by.
     */
    #[Override]
    public function enterNode(Node $node): null
    {
        if ($node instanceof ClassLike && $node->namespacedName !== null) {
            $this->declarations[] = $node;
        }

        return null;
    }

    /**
     * @return list<ClassLike> the declarations of the last traversal, in the order the code
     *                         writes them
     */
    public function declarations(): array
    {
        return $this->declarations;
    }
}
