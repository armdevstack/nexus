<?php

declare(strict_types=1);

namespace Nexus\Graph;

/**
 * A thing in the graph: a route, an action, a model, a table, a column or a migration, with
 * the attributes of its kind and where the source declares it.
 *
 * @phpstan-type Attributes array<string, bool|int|float|string|list<string>|null>
 */
final readonly class Node
{
    /**
     * @param string $label what the node names, as reports show it: the id without its kind,
     *                      such as `posts.user_id`
     * @param Attributes $attributes the facts of its kind, such as the `table` of a model or
     *                               the `type` and `nullable` of a column
     * @param SourceLocation|null $location where the source declares it, when Nexus knows
     */
    public function __construct(
        public NodeId $id,
        public NodeKind $kind,
        public string $label,
        public array $attributes = [],
        public ?SourceLocation $location = null,
    ) {}
}
