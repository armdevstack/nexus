<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Analysis\AnalysisResult;
use Nexus\Analysis\ModelTable;
use Nexus\Analysis\ModelTables;
use Nexus\Check\Check;
use Nexus\Check\Finding;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\Accessors;
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\QueryColumns;
use Nexus\Laravel\RelationKey;
use Nexus\Laravel\RelationKeys;
use Override;

/**
 * The tables of a model and of the models its relations give must have the columns the
 * relations join by. Where the table of a model lacks a key Eloquent reads from the models it
 * loads, such as the user_id `belongsTo(User::class)` reads from a post, the key reads as null
 * and the relation finds nothing; where a table lacks a key Eloquent names in the query of the
 * relation, such as the post_id `hasMany(Comment::class)` looks for in comments, the query
 * fails. A table Nexus did not read in full, a model that may read or query another way, and a
 * key Nexus cannot tell are notices.
 */
final readonly class MissingRelationKeyColumnCheck implements Check
{
    /**
     * @param ModelTables $tables gives the table of a model with its columns
     * @param DroppedColumns $dropped gives the columns the table had, and how it lost them
     * @param RelationKeys $keys reads the keys the relations of a model join by
     * @param MissingColumnDoubts $doubts tells why a missing column may not break the model
     * @param QueryColumns $queries tells whether a model its query loads may have the columns
     *                              of other tables
     * @param Accessors $accessors finds an accessor that gives the attribute of a key
     */
    public function __construct(
        private ModelTables $tables,
        private DroppedColumns $dropped,
        private RelationKeys $keys,
        private MissingColumnDoubts $doubts,
        private QueryColumns $queries,
        private Accessors $accessors,
    ) {}

    /**
     * The name findings and notices of this check carry.
     */
    #[Override]
    public function name(): string
    {
        return 'missing-relation-key-column';
    }

    /**
     * Looks up each key of each relation of every model in the table of the model that holds
     * it. A key of a model whose table no migration creates, such as a model outside the
     * project, is not checked.
     */
    #[Override]
    public function check(AnalysisResult $analysis, DiagnosticScope $diagnostics): array
    {
        $findings = [];

        foreach ($analysis->graph->nodes(NodeKind::Model) as $model) {
            array_push($findings, ...$this->checkModel($analysis, $model, $diagnostics));
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function checkModel(AnalysisResult $analysis, Node $model, DiagnosticScope $diagnostics): array
    {
        $findings = [];

        foreach ($this->keys->of($analysis->classes, $model->label) as $key) {
            $finding = $this->checkKey($analysis, $model, $key, $diagnostics);

            if ($finding !== null) {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    /**
     * A finding for a key the table of its model lacks, or a notice when that may not break the
     * relation.
     */
    private function checkKey(AnalysisResult $analysis, Node $model, RelationKey $key, DiagnosticScope $diagnostics): ?Finding
    {
        $holder = $key->model === $model->label ? $model : $analysis->graph->node(NodeId::model($key->model));
        $table = $holder === null ? null : $this->tables->of($analysis->graph, $holder);

        if ($holder === null || $table === null || ($key->column !== null && ! $table->lacks($key->column))) {
            return null;
        }

        $doubt = $key->doubt ?? $this->doubt($analysis, $holder, $table, $key);

        if ($doubt !== null) {
            $subject = $key->column === null ? "the {$key->kind->value}" : "{$table->table->label}.{$key->column}";
            $diagnostics->notChecked($subject, $doubt, "{$model->label}::{$key->relation}()");

            return null;
        }

        $location = $key->location ?? $model->location;

        return $key->column === null || $location === null ? null : $this->finding($analysis, $model, $holder, $table, $key, $key->column, $location);
    }

    /**
     * Why the missing column may not break the relation: what MissingColumnDoubts tells for the
     * way Eloquent uses the key, and for a key it reads from a model it loaded, an accessor of
     * the attribute, or a query of the model that may give it the columns of other tables.
     */
    private function doubt(AnalysisResult $analysis, Node $holder, ModelTable $table, RelationKey $key): ?Doubt
    {
        $doubt = $this->doubts->of($analysis, $holder, $table, $key->access);

        if ($doubt !== null || $key->access !== AttributeAccess::Read || $key->column === null) {
            return $doubt;
        }

        $accessor = $this->accessors->find($analysis->project, $analysis->classes, $holder->label, $key->column);

        return ($accessor === null ? null : new Doubt("An accessor gives {$holder->label} the attribute {$key->column}, which Nexus does not run.", $accessor->location))
            ?? $this->doubts->of($analysis, $holder, $table, AttributeAccess::Query)
            ?? $this->queries->doubt($analysis->classes, $analysis->calls, $holder->label);
    }

    /**
     * The finding names the table that lacks the column and the relation, and points at the
     * migration that dropped or renamed it, else at the one that creates the table.
     */
    private function finding(AnalysisResult $analysis, Node $model, Node $holder, ModelTable $table, RelationKey $key, string $column, SourceLocation $location): Finding
    {
        $columns = $this->dropped->of($analysis->graph, $holder);
        $dropped = $columns[$column] ?? null;
        $missing = $dropped === null ? "{$table->table->label} has no column {$column}" : "{$dropped->label} is {$this->dropped->change($columns, $dropped)}";
        $relation = "{$model->label}::{$key->relation}()";
        $breaks = $key->access === AttributeAccess::Read
            ? "takes its {$key->kind->value} from it: Eloquent reads the key as null, so the relation finds nothing."
            : "names it as its {$key->kind->value}: the query of the relation fails on the missing column.";

        return new Finding(
            $this->name(),
            "{$table->table->label}.{$column} {$relation}",
            "{$missing}, but {$relation} {$breaks}",
            $location,
            $dropped->location ?? $table->table->location,
        );
    }
}
