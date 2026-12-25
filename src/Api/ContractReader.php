<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\AnalysisResult;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\DatabaseDrivers;

/**
 * Reads the JSON every API resource of an analysis gives, from the models its `wraps` edges
 * name, reading the facts of each model and the default database once.
 */
final readonly class ContractReader
{
    /**
     * @param DatabaseDrivers $drivers reads the driver of the default connection
     * @param ModelReader $models reads the facts of a model
     * @param ResourceJson $resources tells the JSON of a resource
     */
    public function __construct(
        private DatabaseDrivers $drivers,
        private ModelReader $models,
        private ResourceJson $resources,
    ) {}

    /**
     * The contract of the resources of the analysis.
     */
    public function read(AnalysisResult $analysis): ApiContract
    {
        $facts = new ModelFactsLookup($this->models, $analysis, $this->drivers->of($analysis->project));
        $resources = [];

        foreach ($analysis->graph->nodes(NodeKind::Resource) as $resource) {
            $wrapped = array_map(static fn(Node $model): ?ModelFacts => $facts->of($model->label), self::wrapped($analysis->graph, $resource));
            $resources[$resource->label] = $this->resources->of($analysis, $resource->label, array_values(array_filter($wrapped)), $facts);
        }

        ksort($resources);

        return new ApiContract($resources);
    }

    /**
     * @return array<string, Node> the models the resource wraps, by class, sorted
     */
    private static function wrapped(Graph $graph, Node $resource): array
    {
        $models = [];

        foreach ($graph->edgesFrom($resource->id, EdgeKind::Wraps) as $edge) {
            $model = $graph->node($edge->target);

            if ($model !== null) {
                $models[$model->label] = $model;
            }
        }

        ksort($models);

        return $models;
    }
}
