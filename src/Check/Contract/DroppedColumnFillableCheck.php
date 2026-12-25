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
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\AttributeHandling;
use Nexus\Laravel\Casts;
use Nexus\Laravel\CastTypes;
use Nexus\Laravel\Fillable;
use Nexus\Laravel\ModelCasts;
use Nexus\Laravel\Mutators;
use Nexus\Laravel\NamedAttribute;
use Override;

/**
 * A model must not let fill() set a column a migration dropped or renamed. `create()`,
 * `update()` and `fill()` set every fillable attribute their input holds, so when a form or an
 * API request still sends the old name, saving the model fails on the missing column. A
 * mutator or a cast class may send the value elsewhere, so such an attribute is a notice.
 */
final readonly class DroppedColumnFillableCheck implements Check
{
    /**
     * @param DroppedColumns $columns gives the dropped columns of a model's table
     * @param Fillable $fillable reads the attributes a model lets fill() set
     * @param Mutators $mutators finds the mutator Eloquent calls to set an attribute
     * @param Casts $casts reads the casts of a model
     * @param CastTypes $castTypes tells which casts write the attribute's own name
     * @param AttributeHandling $handling tells whether the model writes its attributes the way
     *                                    Nexus follows
     */
    public function __construct(
        private DroppedColumns $columns,
        private Fillable $fillable,
        private Mutators $mutators,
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
        return 'dropped-column-fillable';
    }

    /**
     * Looks up every dropped column of every model's table among the model's fillable
     * attributes. Fillable attributes Nexus cannot read, and an attribute that a mutator, a
     * cast class or a way of writing it does not follow may send elsewhere, are notices.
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
        $fillable = $columns === [] ? null : $this->fillable->of($analysis->project, $analysis->classes, $model->label);

        if ($fillable === null) {
            return [];
        }

        if ($fillable->doubt !== null) {
            // An attribute Nexus cannot read may name any dropped column the readable ones do not.
            foreach ($fillable->unlisted($columns) as $column) {
                $diagnostics->notChecked($column->label, $fillable->doubt);
            }
        }

        $named = array_filter($fillable->names, static fn(NamedAttribute $name): bool => isset($columns[$name->column()]));

        if ($named === []) {
            return [];
        }

        // Read once for the model, however many of its attributes are named.
        $casts = $this->casts->of($analysis->project, $analysis->classes, $model->label);
        $writing = $this->handling->doubt($analysis->classes, $model->label, AttributeAccess::Write);
        $findings = [];

        foreach ($named as $name) {
            $column = $columns[$name->column()];
            // setAttribute() writes a JSON path into its column before it looks for a mutator or a cast.
            // Code that replaces the list may leave the attribute out of it.
            $doubt = $this->columns->doubt($column)
                ?? ($fillable->mayRemove ? $fillable->doubt : null)
                ?? ($name->name === $name->column() ? $this->attributeDoubt($analysis, $model, $name, $casts) : null)
                ?? $writing;

            if ($doubt !== null) {
                $diagnostics->notChecked($column->label, $doubt);
            } else {
                $findings[] = $this->finding($columns, $column, $name);
            }
        }

        return $findings;
    }

    /**
     * Why the mutator or the cast of the attribute may write it somewhere other than its
     * column; null when neither does.
     */
    private function attributeDoubt(AnalysisResult $analysis, Node $model, NamedAttribute $name, ModelCasts $casts): ?Doubt
    {
        $mutator = $this->mutators->find($analysis->project, $analysis->classes, $model->label, $name->name);

        if ($mutator !== null) {
            return new Doubt($mutator->doubt ?? "Eloquent sets {$name->name} through the mutator {$mutator->method}, which Nexus does not follow.", $mutator->location);
        }

        $cast = array_find($casts->of($name->name), fn(string $cast): bool => ! $this->castTypes->setsOwnAttribute($analysis->classes, $cast));

        return $casts->doubtFor($name->name, $model->label)
            ?? ($cast === null ? null : new Doubt("Eloquent sets {$name->name} through the cast {$cast}, whose set() Nexus does not read.", $name->location));
    }

    /**
     * @param array<string, Node> $columns the dropped columns of the table
     */
    private function finding(array $columns, Node $column, NamedAttribute $name): Finding
    {
        return new Finding(
            $this->name(),
            "{$column->label} {$name->declaredBy} {$name->name}",
            "{$column->label} is {$this->columns->change($columns, $column)}, but {$name->declaredBy} lists {$name->name} as fillable: "
                . 'create(), update() and fill() set it from their input, and saving the model then fails on the missing column.',
            $name->location,
            $column->location,
        );
    }
}
