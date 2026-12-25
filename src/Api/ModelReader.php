<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\AnalysisResult;
use Nexus\Analysis\ModelTables;
use Nexus\Graph\Node;
use Nexus\Laravel\Casts;
use Nexus\Laravel\DatabaseDrivers;
use Nexus\Laravel\Eloquent;
use Nexus\Laravel\KeyCasts;
use Nexus\Laravel\ProjectDatabase;
use Nexus\Laravel\SoftDeletes;
use Nexus\Laravel\Timestamps;

/**
 * Reads the facts that decide the JSON of the attributes of a model, from its source, the
 * graph and the database config of the project.
 */
final readonly class ModelReader
{
    /**
     * @param Eloquent $eloquent tells the key and the connection of the model
     * @param DatabaseDrivers $drivers tells the driver of a connection the model names
     */
    public function __construct(
        private Eloquent $eloquent,
        private Casts $casts,
        private KeyCasts $keyCasts,
        private Timestamps $timestamps,
        private SoftDeletes $softDeletes,
        private ModelTables $tables,
        private DatabaseDrivers $drivers,
    ) {}

    /**
     * The facts of the model node of the analysis.
     *
     * @param ProjectDatabase $default the driver of the default connection, read once a run
     */
    public function read(AnalysisResult $analysis, Node $model, ProjectDatabase $default): ModelFacts
    {
        [$project, $classes, $class] = [$analysis->project, $analysis->classes, $model->label];

        return new ModelFacts(
            $class,
            $model->location,
            $this->casts->of($project, $classes, $class),
            $this->eloquent->keyName($classes, $class),
            $this->keyCasts->of($project, $classes, $class),
            $this->timestamps->of($project, $classes, $class),
            $this->softDeletes->of($project, $classes, $class),
            $this->tables->of($analysis->graph, $model),
            $this->database($analysis, $class, $default),
        );
    }

    private function database(AnalysisResult $analysis, string $model, ProjectDatabase $default): ProjectDatabase
    {
        $connection = $this->eloquent->connection($analysis->classes, $model);

        return match (true) {
            $connection->doubt !== null => new ProjectDatabase(null, $connection->doubt->reason),
            $connection->name === null => $default,
            default => $this->drivers->connection($analysis->project, $connection->name),
        };
    }
}
