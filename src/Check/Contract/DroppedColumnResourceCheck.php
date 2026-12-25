<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Analysis\AnalysisResult;
use Nexus\Analysis\ModelTables;
use Nexus\Check\Check;
use Nexus\Check\Finding;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\Accessors;
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\AttributeHandling;
use Nexus\Laravel\Casts;
use Nexus\Laravel\CastTypes;
use Nexus\Laravel\ModelCasts;
use Nexus\Laravel\NamedAttribute;
use Nexus\Laravel\NamedAttributes;
use Nexus\Laravel\ResourceAttributes;
use Override;

/**
 * An API resource must not read a column a migration dropped or renamed from the model it
 * wraps. The model has no such attribute any more, so reading it gives null, and the field the
 * resource builds from it is null or left out of every response, which API clients take for
 * data. An attribute the model makes with an accessor or a relation is not a column, and a
 * cast class or a model that reads attributes its own way may give something else, so those
 * are notices.
 */
final readonly class DroppedColumnResourceCheck implements Check
{
    /**
     * @param DroppedColumns $columns gives the dropped columns of a model's table
     * @param ModelTables $tables gives the columns of a model's table
     * @param ResourceAttributes $reads reads the attributes a resource takes from its model
     * @param Accessors $accessors finds the accessor that makes an attribute instead
     * @param Casts $casts reads the casts of a model
     * @param CastTypes $castTypes tells which casts read the attribute's own column
     * @param AttributeHandling $handling tells whether the model reads its attributes the way
     *                                    Nexus follows
     */
    public function __construct(
        private DroppedColumns $columns,
        private ModelTables $tables,
        private ResourceAttributes $reads,
        private Accessors $accessors,
        private Casts $casts,
        private CastTypes $castTypes,
        private AttributeHandling $handling,
    ) {}

    /**
     * The name findings and notices of this check carry.
     */
    #[Override]
    public function name(): string
    {
        return 'dropped-column-resource';
    }

    /**
     * Looks up every dropped column of the table of every model a resource wraps among the
     * attributes the resource reads.
     */
    #[Override]
    public function check(AnalysisResult $analysis, DiagnosticScope $diagnostics): array
    {
        $findings = [];

        foreach ($analysis->graph->nodes(NodeKind::Resource) as $resource) {
            array_push($findings, ...$this->checkResource($analysis, $resource, $diagnostics));
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function checkResource(AnalysisResult $analysis, Node $resource, DiagnosticScope $diagnostics): array
    {
        $models = [];

        foreach ($analysis->graph->edgesFrom($resource->id, EdgeKind::Wraps) as $edge) {
            $model = $analysis->graph->node($edge->target);

            if ($model !== null) {
                $models[$model->label] = $model;
            }
        }

        $dropped = array_filter(array_map(fn(Node $model): array => $this->columns->of($analysis->graph, $model), $models));

        if ($dropped === []) {
            return [];
        }

        $reads = $this->reads->of($analysis->project, $analysis->classes, $resource->label);
        $findings = [];

        foreach ($dropped as $model => $columns) {
            array_push($findings, ...$this->checkModel($analysis, $resource, $models[$model], $models, $columns, $reads, $diagnostics));
        }

        return $findings;
    }

    /**
     * @param array<string, Node> $models every model the resource wraps, by class
     * @param array<string, Node> $columns the dropped columns of the model's table, by name
     *
     * @return list<Finding>
     */
    private function checkModel(AnalysisResult $analysis, Node $resource, Node $model, array $models, array $columns, NamedAttributes $reads, DiagnosticScope $diagnostics): array
    {
        if ($reads->doubt !== null) {
            // A read Nexus cannot see may be of any dropped column the readable ones do not name.
            foreach ($reads->unlisted($columns) as $column) {
                $diagnostics->notChecked($column->label, $reads->doubt, $resource->label);
            }
        }

        $named = array_intersect_key($reads->names, $columns);

        if ($named === []) {
            return [];
        }

        // Read once for the model, however many of its attributes the resource reads.
        $casts = $this->casts->of($analysis->project, $analysis->classes, $model->label);
        $reading = $this->handling->doubt($analysis->classes, $model->label, AttributeAccess::Read);
        $findings = [];

        foreach ($named as $name => $read) {
            // An accessor or a relation of the model makes the attribute, whatever the table holds.
            if ($this->madeByModel($analysis, $model, $name)) {
                continue;
            }

            $column = $columns[$name];
            $doubt = $this->columns->doubt($column)
                ?? $this->queryDoubt($analysis, $resource, $model, $read)
                ?? $this->doubt($analysis, $model, $read, $models, $casts, $reading);

            if ($doubt !== null) {
                $diagnostics->notChecked($column->label, $doubt, $resource->label);
            } else {
                $findings[] = $this->finding($model, $columns, $column, $read);
            }
        }

        return $findings;
    }

    /**
     * Why the query that gives the model may hold the attribute instead of the table: a place
     * that creates the resource from a query that picks or adds columns of its own, or a name
     * of an aggregate of a relation of the model, which withCount() and the like add.
     */
    private function queryDoubt(AnalysisResult $analysis, Node $resource, Node $model, NamedAttribute $read): ?Doubt
    {
        $shaped = $resource->attributes['shaped_creation'] ?? null;

        if (is_string($shaped)) {
            return new Doubt("The resource is created from a query that picks or adds columns of its own, at {$shaped}, which may give {$read->name}.", SourceLocation::parse($shaped));
        }

        $relation = $this->aggregatedRelation($analysis, $model, $read->name);

        return $relation === null ? null : new Doubt(
            "{$read->name} is named like an aggregate of the relation {$model->label}::{$relation}(), which a query adds with withCount() or a method like it.",
            $read->location,
        );
    }

    /**
     * The relation of the model whose aggregate the name is, as Eloquent names one:
     * `comments_count` and `comments_exists`, or `comments_sum_votes` for withSum(); null for
     * another name.
     */
    private function aggregatedRelation(AnalysisResult $analysis, Node $model, string $name): ?string
    {
        if (preg_match('/^(.+?)_(?:count|exists|(?:sum|avg|min|max)_.+)$/', $name, $parts) !== 1) {
            return null;
        }

        $relation = lcfirst(str_replace('_', '', ucwords($parts[1], '_')));

        return $analysis->classes->declaringPart($model->label, $relation) === null ? null : $relation;
    }

    private function madeByModel(AnalysisResult $analysis, Node $model, string $name): bool
    {
        return $this->accessors->find($analysis->project, $analysis->classes, $model->label, $name) !== null
            || $analysis->classes->declaringPart($model->label, $name) !== null;
    }

    /**
     * Why reading the attribute may not give null: another model the resource wraps whose
     * table has the column, the cast, then the way the model reads its attributes; null when
     * it gives null.
     *
     * @param array<string, Node> $models
     */
    private function doubt(AnalysisResult $analysis, Node $model, NamedAttribute $read, array $models, ModelCasts $casts, ?Doubt $reading): ?Doubt
    {
        foreach ($models as $other) {
            $table = $other === $model ? null : $this->tables->of($analysis->graph, $other);

            if ($other !== $model && $table === null) {
                return new Doubt("The resource also wraps {$other->label}, whose table Nexus does not know, so the read may be for that model.", $read->location);
            }

            if ($table !== null && ! $table->lacks($read->name)) {
                return new Doubt("The resource also wraps {$other->label}, whose table has {$read->name}, and Nexus does not tell which model the read is for.", $read->location);
            }
        }

        $cast = array_find($casts->of($read->name), fn(string $cast): bool => ! $this->castTypes->readsOwnAttribute($analysis->classes, $cast));

        return $casts->doubtFor($read->name, $model->label)
            ?? ($cast === null ? null : new Doubt("{$model->label} reads {$read->name} through {$cast}, whose get() may build it from other columns.", $casts->locations[$read->name] ?? $read->location))
            ?? $reading;
    }

    /**
     * @param array<string, Node> $columns the dropped columns of the table
     */
    private function finding(Node $model, array $columns, Node $column, NamedAttribute $read): Finding
    {
        return new Finding(
            $this->name(),
            "{$column->label} {$read->declaredBy} {$read->name} {$model->label}",
            "{$column->label} is {$this->columns->change($columns, $column)}, but {$read->declaredBy} reads {$read->name} from {$model->label}: "
                . 'the attribute is always null, or throws a MissingAttributeException where Model::preventAccessingMissingAttributes() is on, '
                . 'so the field built from it is null or left out of every response.',
            $read->location,
            $column->location,
        );
    }
}
