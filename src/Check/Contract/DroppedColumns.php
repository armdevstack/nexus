<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\SourceLocation;

/**
 * The column names a model's table no longer has, because a migration dropped or renamed the
 * column, which the contract checks hold the model's code against.
 */
final readonly class DroppedColumns
{
    /**
     * @return array<string, Node> the dropped columns of the table the model maps to, by name
     */
    public function of(Graph $graph, Node $model): array
    {
        $columns = [];

        foreach ($graph->edgesFrom($model->id, EdgeKind::MapsTo) as $mapping) {
            foreach ($graph->edgesFrom($mapping->target, EdgeKind::HadColumn) as $edge) {
                $column = $graph->node($edge->target);
                $name = $column?->attributes['name'] ?? null;

                if ($column !== null && is_string($name)) {
                    $columns[$name] = $column;
                }
            }
        }

        return $columns;
    }

    /**
     * Why the column may be back: a migration changes its table after the column went in a
     * way Nexus could not read, such as raw SQL or a macro. Null when it read every later
     * change.
     */
    public function doubt(Node $column): ?Doubt
    {
        $unread = $column->attributes['unread'] ?? null;

        return is_string($unread)
            ? new Doubt("A migration changes its table after it went, at {$unread}, in a way Nexus could not read, so it may be back.", SourceLocation::parse($unread))
            : null;
    }

    /**
     * How the table lost the column, as a finding says it after `posts.status is`: `dropped`,
     * `renamed to state` with the name the column has now after every rename, or, when a
     * later migration drops what it was renamed to, `renamed to state, which a later
     * migration drops`.
     *
     * @param array<string, Node> $columns the dropped columns of the table, as of() gives them
     */
    public function change(array $columns, Node $column): string
    {
        $renamedTo = $this->renamedTo($column);
        $current = $this->currentName($columns, $column);

        return match (true) {
            $renamedTo === null => 'dropped',
            $current !== null => "renamed to {$current}",
            default => "renamed to {$renamedTo}, which a later migration " . ($this->renamedTo($columns[$renamedTo] ?? $column) === null ? 'drops' : 'renames and drops'),
        };
    }

    /**
     * The name the column has now, after every rename; null when it was dropped, at once or
     * after a rename.
     *
     * @param array<string, Node> $columns the dropped columns of the table, as of() gives them
     */
    public function currentName(array $columns, Node $column): ?string
    {
        $name = $this->renamedTo($column);

        // Each step leaves one more dropped column behind, so the chain ends within their count.
        for ($steps = count($columns); $name !== null && isset($columns[$name]) && $steps > 0; $steps--) {
            $name = $this->renamedTo($columns[$name]);
        }

        return $name === null || isset($columns[$name]) ? null : $name;
    }

    private function renamedTo(Node $column): ?string
    {
        $renamedTo = $column->attributes['renamed_to'] ?? null;

        return is_string($renamedTo) ? $renamedTo : null;
    }
}
