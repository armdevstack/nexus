<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\AnalysisResult;
use Nexus\Graph\NodeId;
use Nexus\Laravel\ProjectDatabase;

/**
 * The facts of the models of one analysis, each read once, when first asked for: those of
 * the models the resources wrap, and those of the models their relations load.
 */
final class ModelFactsLookup
{
    /**
     * @var array<string, ModelFacts|null> each model asked for, lowercase => its facts
     */
    private array $read = [];

    /**
     * @param ModelReader $reader reads the facts of a model
     * @param ProjectDatabase $default the driver of the default connection, read once a run
     */
    public function __construct(
        private readonly ModelReader $reader,
        private readonly AnalysisResult $analysis,
        private readonly ProjectDatabase $default,
    ) {}

    /**
     * @return ModelFacts|null the facts of the model; null for a class that is no model node
     *                         of the graph
     */
    public function of(string $model): ?ModelFacts
    {
        $key = strtolower(ltrim($model, '\\'));

        if (! array_key_exists($key, $this->read)) {
            $node = $this->analysis->graph->node(NodeId::model(ltrim($model, '\\')));
            $this->read[$key] = $node === null ? null : $this->reader->read($this->analysis, $node, $this->default);
        }

        return $this->read[$key];
    }
}
