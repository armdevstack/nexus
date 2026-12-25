<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;

/**
 * Finds the table of a model with the columns the migrations leave it: the checks tell from
 * them which column a model needs is missing, and the API contracts what JSON a column gives.
 */
final readonly class ModelTables
{
    /**
     * @return ModelTable|null the table the model maps to; null when no migration creates it,
     *                         so that Nexus does not know its columns
     */
    public function of(Graph $graph, Node $model): ?ModelTable
    {
        foreach ($graph->edgesFrom($model->id, EdgeKind::MapsTo) as $mapping) {
            $table = $graph->node($mapping->target);

            if ($table === null || ($table->attributes['created_by'] ?? null) === null) {
                continue;
            }

            $columns = [];

            foreach ($graph->edgesFrom($table->id, EdgeKind::HasColumn) as $edge) {
                $column = $graph->node($edge->target);
                $name = $column?->attributes['name'] ?? null;

                if ($column !== null && is_string($name)) {
                    $columns[$name] = $column;
                }
            }

            return new ModelTable($table, $columns);
        }

        return null;
    }
}
