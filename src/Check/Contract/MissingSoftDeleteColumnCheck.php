<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Analysis\AnalysisResult;
use Nexus\Analysis\ModelTable;
use Nexus\Analysis\ModelTables;
use Nexus\Check\Check;
use Nexus\Check\Finding;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\SoftDeletes;
use Override;

/**
 * The table of a model that uses SoftDeletes must have the column the trait filters on.
 * Every query of such a model asks for the rows where `deleted_at` is null, so when the table
 * has no such column, every query of the model fails. A table Nexus did not read in full, and
 * a model that may query another way, are notices.
 */
final readonly class MissingSoftDeleteColumnCheck implements Check
{
    /**
     * @param ModelTables $tables gives the table of a model with its columns
     * @param SoftDeletes $softDeletes reads the column a soft deleting model filters on
     * @param MissingColumnDoubts $doubts tells why a missing column may not break the model
     */
    public function __construct(
        private ModelTables $tables,
        private SoftDeletes $softDeletes,
        private MissingColumnDoubts $doubts,
    ) {}

    /**
     * The name findings and notices of this check carry.
     */
    #[Override]
    public function name(): string
    {
        return 'missing-soft-delete-column';
    }

    /**
     * Looks up the soft delete column of every model that uses SoftDeletes in its table.
     */
    #[Override]
    public function check(AnalysisResult $analysis, DiagnosticScope $diagnostics): array
    {
        $findings = [];

        foreach ($analysis->graph->nodes(NodeKind::Model) as $model) {
            $table = $this->tables->of($analysis->graph, $model);
            $finding = $table === null ? null : $this->checkModel($analysis, $model, $table, $diagnostics);

            if ($finding !== null) {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    private function checkModel(AnalysisResult $analysis, Node $model, ModelTable $table, DiagnosticScope $diagnostics): ?Finding
    {
        $softDeletes = $this->softDeletes->of($analysis->project, $analysis->classes, $model->label);
        $column = $softDeletes->column;

        if ($column === null || ! $table->lacks($column)) {
            return null;
        }

        $doubt = $softDeletes->doubt ?? $this->doubts->of($analysis, $model, $table, AttributeAccess::Query);

        if ($doubt !== null) {
            $diagnostics->notChecked("{$table->table->label}.{$column}", $doubt);

            return null;
        }

        return $model->location === null ? null : new Finding(
            $this->name(),
            "{$table->table->label}.{$column} {$model->label}",
            "{$table->table->label} has no column {$column}, but {$model->label} uses SoftDeletes: every query of the model asks for the rows where {$column} is null, which fails on the missing column.",
            $model->location,
            $table->table->location,
        );
    }
}
