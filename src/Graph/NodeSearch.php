<?php

declare(strict_types=1);

namespace Nexus\Graph;

/**
 * Finds the nodes of a graph by what a person or a coding agent writes of them: a part of a
 * name to search for, or a name that stands for a node.
 */
final readonly class NodeSearch
{
    /**
     * @param string $text a part of an id, in any case; every node matches the empty text
     *
     * @return list<Node> the nodes whose id holds the text, only of the kind when one is
     *                    given, sorted by id
     */
    public function find(Graph $graph, string $text, ?NodeKind $kind = null): array
    {
        return array_values(array_filter(
            $graph->nodes($kind),
            static fn(Node $node): bool => $text === '' || stripos($node->id->value, $text) !== false,
        ));
    }

    /**
     * The nodes a name stands for: the node with that id, such as `table:posts`; else each
     * node the name is the label of, in any case, as `posts` is of a table and `App\Models\Post`
     * of a model, and may be of a resource too.
     *
     * @return list<Node> one node for a name that tells it apart, several for a name nodes of
     *                    more kinds share, none for a name of no node; only of the kind when
     *                    one is given, sorted by id
     */
    public function named(Graph $graph, string $name, ?NodeKind $kind = null): array
    {
        $nodes = $graph->nodes($kind);
        $exact = array_filter($nodes, static fn(Node $node): bool => $node->id->value === $name);

        return array_values($exact !== [] ? $exact : array_filter(
            $nodes,
            static fn(Node $node): bool => strcasecmp($node->label, ltrim($name, '\\')) === 0,
        ));
    }
}
