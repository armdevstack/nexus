<?php

declare(strict_types=1);

namespace Nexus\Discovery\Model;

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\Eloquent;
use Nexus\Php\ClassInfo;
use Override;

/**
 * Adds the project's Eloquent models to the graph, each linked to the table it maps to with
 * how sure Nexus is of that table. Runs after the migration collector, whose tables it links
 * to.
 */
final readonly class ModelCollector implements Collector
{
    /**
     * @param Eloquent $eloquent decides which classes are models and which table each maps to
     */
    public function __construct(
        private Eloquent $eloquent,
    ) {}

    /**
     * The source of its diagnostics, such as the notice for a model whose table no migration
     * creates.
     */
    #[Override]
    public function name(): string
    {
        return 'models';
    }

    /**
     * False: models are read from the project's source, never loaded.
     */
    #[Override]
    public function runsProjectCode(): bool
    {
        return false;
    }

    /**
     * Adds a node for each model of the project and a `maps_to` edge to its table. A table no
     * migration creates is added as created by nothing and reported, and so is a doubt about
     * the table, such as a `getTable()` Nexus does not run.
     */
    #[Override]
    public function collect(AnalysisContext $context): void
    {
        foreach ($context->classes->all() as $class) {
            if ($this->eloquent->isModel($context->classes, $class)) {
                $this->addModel($class, $context);
            }
        }
    }

    private function addModel(ClassInfo $class, AnalysisContext $context): void
    {
        $mapping = $this->eloquent->table($context->classes, $class->name);
        $modelId = NodeId::model($class->name);
        $tableId = NodeId::table($mapping->table);

        $context->graph->addNode(new Node(
            $modelId,
            NodeKind::Model,
            $class->name,
            ['table' => $mapping->table, 'pivot' => $this->eloquent->isPivot($context->classes, $class->name)],
            $class->location,
        ));

        if (! $context->graph->hasNode($tableId)) {
            $context->graph->addNode(new Node($tableId, NodeKind::Table, $mapping->table, ['created_by' => null, 'unread' => null]));
            $context->diagnostics->notice(
                $this->name(),
                "Model {$class->name} maps to table {$mapping->table}, which no migration creates.",
                $class->location,
            );
        }

        if ($mapping->doubt !== null) {
            $context->diagnostics->notice($this->name(), $mapping->doubt->reason, $mapping->doubt->location);
        }

        $context->graph->addEdge(new Edge($modelId, $tableId, EdgeKind::MapsTo, $mapping->confidence, $mapping->evidence));
    }
}
