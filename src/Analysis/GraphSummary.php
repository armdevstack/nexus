<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\NodeKind;

/**
 * How many routes, actions, models, resources, tables, columns and migrations a graph holds,
 * and how many links from actions to models, from resources to models and foreign keys
 * between columns.
 */
final readonly class GraphSummary
{
    /**
     * @param int $modelUses the links from an action, a job or a listener to a model its code
     *                       uses
     * @param int $modelWrites the links from an action, a job or a listener to a model whose
     *                         rows its code writes
     * @param int $resourceModels the links from an API resource to a model it wraps
     * @param int $foreignKeys the links from a column to the column it references
     */
    public function __construct(
        public int $routes,
        public int $actions,
        public int $jobs,
        public int $listeners,
        public int $modelUses,
        public int $modelWrites,
        public int $models,
        public int $resources,
        public int $resourceModels,
        public int $tables,
        public int $columns,
        public int $foreignKeys,
        public int $migrations,
    ) {}

    /**
     * Counts the nodes and edges of each kind the summary shows.
     */
    public static function of(Graph $graph): self
    {
        return new self(
            routes: $graph->countNodes(NodeKind::Route),
            actions: $graph->countNodes(NodeKind::Action),
            jobs: $graph->countNodes(NodeKind::Job),
            listeners: $graph->countNodes(NodeKind::Listener),
            modelUses: $graph->countEdges(EdgeKind::Uses),
            modelWrites: $graph->countEdges(EdgeKind::Writes),
            models: $graph->countNodes(NodeKind::Model),
            resources: $graph->countNodes(NodeKind::Resource),
            resourceModels: $graph->countEdges(EdgeKind::Wraps),
            tables: $graph->countNodes(NodeKind::Table),
            columns: $graph->countNodes(NodeKind::Column),
            foreignKeys: $graph->countEdges(EdgeKind::References),
            migrations: $graph->countNodes(NodeKind::Migration),
        );
    }

    /**
     * The counts as the JSON report of `analyze` writes them under `summary`.
     *
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'routes' => $this->routes,
            'actions' => $this->actions,
            'jobs' => $this->jobs,
            'listeners' => $this->listeners,
            'model_uses' => $this->modelUses,
            'model_writes' => $this->modelWrites,
            'models' => $this->models,
            'resources' => $this->resources,
            'resource_models' => $this->resourceModels,
            'tables' => $this->tables,
            'columns' => $this->columns,
            'foreign_keys' => $this->foreignKeys,
            'migrations' => $this->migrations,
        ];
    }
}
