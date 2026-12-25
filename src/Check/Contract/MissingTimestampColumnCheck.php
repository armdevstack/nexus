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
use Nexus\Laravel\Timestamps;
use Override;

/**
 * The table of a model that uses timestamps must have the columns Eloquent sets. Unless it turns
 * `$timestamps` off, a model sets `created_at` when it inserts and `updated_at` on every insert
 * and update, so when its table has no such column, every insert, or every insert and update,
 * fails. A table Nexus did not read in full, and a model that may save another way, are notices.
 */
final readonly class MissingTimestampColumnCheck implements Check
{
    /**
     * @param ModelTables $tables gives the table of a model with its columns
     * @param Timestamps $timestamps reads the timestamp columns a model sets
     * @param MissingColumnDoubts $doubts tells why a missing column may not break the model
     */
    public function __construct(
        private ModelTables $tables,
        private Timestamps $timestamps,
        private MissingColumnDoubts $doubts,
    ) {}

    /**
     * The name findings and notices of this check carry.
     */
    #[Override]
    public function name(): string
    {
        return 'missing-timestamp-column';
    }

    /**
     * Looks up the timestamp columns of every model in its table. Pivot models are left out:
     * the relation that makes them decides their timestamps.
     */
    #[Override]
    public function check(AnalysisResult $analysis, DiagnosticScope $diagnostics): array
    {
        $findings = [];

        foreach ($analysis->graph->nodes(NodeKind::Model) as $model) {
            $table = ($model->attributes['pivot'] ?? false) === true ? null : $this->tables->of($analysis->graph, $model);

            if ($table !== null) {
                array_push($findings, ...$this->checkModel($analysis, $model, $table, $diagnostics));
            }
        }

        return $findings;
    }

    /**
     * @return list<Finding>
     */
    private function checkModel(AnalysisResult $analysis, Node $model, ModelTable $table, DiagnosticScope $diagnostics): array
    {
        $timestamps = $this->timestamps->of($analysis->project, $analysis->classes, $model->label);
        $missing = array_filter($timestamps->columns(), $table->lacks(...), ARRAY_FILTER_USE_KEY);
        $doubt = $missing === [] ? null : $timestamps->doubt ?? $this->doubts->of($analysis, $model, $table, AttributeAccess::Stamp);
        $findings = [];

        foreach ($missing as $column => $when) {
            if ($doubt !== null) {
                $diagnostics->notChecked("{$table->table->label}.{$column}", $doubt);
            } elseif ($model->location !== null) {
                $findings[] = new Finding(
                    $this->name(),
                    "{$table->table->label}.{$column} {$model->label}",
                    "{$table->table->label} has no column {$column}, but {$model->label} uses timestamps: Eloquent sets {$column} on every {$when}, which fails on the missing column.",
                    $model->location,
                    $table->table->location,
                );
            }
        }

        return $findings;
    }
}
