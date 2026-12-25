<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\SourceLocation;

/**
 * The columns of a model's table that the migrations leave nullable, which the contract checks
 * hold the model's code and declarations against.
 */
final readonly class NullableColumns
{
    /**
     * @return array<string, Node> the nullable columns of the table the model maps to, by name
     */
    public function of(Graph $graph, Node $model): array
    {
        $columns = [];

        foreach ($graph->edgesFrom($model->id, EdgeKind::MapsTo) as $mapping) {
            foreach ($graph->edgesFrom($mapping->target, EdgeKind::HasColumn) as $edge) {
                $column = $graph->node($edge->target);
                $name = $column?->attributes['name'] ?? null;

                if ($column?->attributes['nullable'] === true && is_string($name)) {
                    $columns[$name] = $column;
                }
            }
        }

        return $columns;
    }

    /**
     * Why the column may not be nullable any more: a migration changes its table after the
     * column is defined in a way Nexus could not read, such as raw SQL. Null when it read
     * every later change.
     */
    public function doubt(Node $column): ?Doubt
    {
        $unread = $column->attributes['unread'] ?? null;

        return is_string($unread)
            ? new Doubt("A migration changes its table after it is defined, at {$unread}, in a way Nexus could not read, so it may not be nullable any more.", SourceLocation::parse($unread))
            : null;
    }
}
