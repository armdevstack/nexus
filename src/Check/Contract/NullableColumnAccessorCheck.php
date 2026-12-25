<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Analysis\AnalysisResult;
use Nexus\Check\Check;
use Nexus\Check\Finding;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\Accessor;
use Nexus\Laravel\Accessors;
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\AttributeHandling;
use Override;

/**
 * The accessor of a column the migrations make nullable must take null. Eloquent passes the
 * raw value of the column to the accessor, so one declared to take `string $value` throws a
 * TypeError on every row where the column is NULL, wherever the attribute is read: in code,
 * in `toArray()` and in every JSON response that includes the model.
 */
final readonly class NullableColumnAccessorCheck implements Check
{
    /**
     * @param NullableColumns $columns gives the nullable columns of a model's table
     * @param Accessors $accessors finds the accessor Eloquent calls for a column
     * @param AttributeHandling $handling tells whether the model reads its attributes the way
     *                                    Nexus follows
     */
    public function __construct(
        private NullableColumns $columns,
        private Accessors $accessors,
        private AttributeHandling $handling,
    ) {}

    /**
     * The name findings and notices of this check carry.
     */
    #[Override]
    public function name(): string
    {
        return 'nullable-column-accessor';
    }

    /**
     * Looks at the accessor of every nullable column of every model's table. An accessor whose
     * getter Nexus cannot read is a notice: that column is not checked.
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
        $columns = $this->columns->of($analysis->graph, $model);
        $reading = $columns === [] ? null : $this->handling->doubt($analysis->classes, $model->label, AttributeAccess::Read);
        $findings = [];

        foreach ($columns as $name => $column) {
            $accessor = $this->accessors->find($analysis->project, $analysis->classes, $model->label, $name);

            if ($accessor?->doubt !== null) {
                $diagnostics->notChecked($column->label, new Doubt($accessor->doubt, $accessor->location));

                continue;
            }

            $doubt = $accessor?->rejectsNull === true ? $this->columns->doubt($column) ?? $reading : null;

            if ($doubt !== null) {
                $diagnostics->notChecked($column->label, $doubt);
            } elseif ($accessor?->rejectsNull === true) {
                $findings[] = $this->finding($column, $accessor);
            }
        }

        return $findings;
    }

    /**
     * The finding names the accessor, which names the class that declares it, so that models
     * sharing the accessor and the table give one finding.
     */
    private function finding(Node $column, Accessor $accessor): Finding
    {
        return new Finding(
            $this->name(),
            "{$column->label} {$accessor->method}",
            "{$column->label} is nullable, but the accessor {$accessor->method} takes it as {$accessor->valueType}: reading the attribute where the column is NULL throws a TypeError.",
            $accessor->location,
            $column->location,
        );
    }
}
