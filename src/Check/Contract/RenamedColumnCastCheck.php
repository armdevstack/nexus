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
use Nexus\Laravel\Accessors;
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\AttributeHandling;
use Nexus\Laravel\Casts;
use Nexus\Laravel\CastTypes;
use Nexus\Laravel\Eloquent;
use Nexus\Laravel\ModelCasts;
use Nexus\Laravel\SoftDeletes;
use Nexus\Laravel\Timestamps;
use Override;

/**
 * A cast must follow its column through a rename. When a migration renames a column and the
 * model still casts the old name, Eloquent reads the new one as the database returns it: a
 * string where the code expects a date, an array or an enum, and for `encrypted` the stored
 * ciphertext on a read and the plain value on a write, which is then saved unencrypted. A cast left on a column that was dropped does no harm and
 * is not reported.
 */
final readonly class RenamedColumnCastCheck implements Check
{
    /**
     * @param DroppedColumns $columns gives the renamed columns of a model's table
     * @param Casts $casts reads the casts of a model and the entry of each
     * @param CastTypes $castTypes tells which casts read the attribute's own column
     * @param Accessors $accessors finds the accessor that makes an attribute instead of a cast
     * @param AttributeHandling $handling tells whether the model reads its attributes the way
     *                                    Nexus follows
     * @param Eloquent $eloquent gives the key of a model, which Eloquent casts itself
     * @param Timestamps $timestamps gives the timestamp columns, which Eloquent reads as dates
     * @param SoftDeletes $softDeletes gives the soft delete column, which SoftDeletes casts
     */
    public function __construct(
        private DroppedColumns $columns,
        private Casts $casts,
        private CastTypes $castTypes,
        private Accessors $accessors,
        private AttributeHandling $handling,
        private Eloquent $eloquent,
        private Timestamps $timestamps,
        private SoftDeletes $softDeletes,
    ) {}

    /**
     * The name findings and notices of this check carry.
     */
    #[Override]
    public function name(): string
    {
        return 'renamed-column-cast';
    }

    /**
     * Looks for every renamed column of every model's table whose old name the model casts
     * and whose new name it does not. Casts Nexus cannot read, a cast class whose get() it
     * does not read, and a model that may read its attributes another way, are notices.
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
        $renamed = array_filter(
            array_map(fn(Node $column): ?string => $this->columns->currentName($columns, $column), $columns),
            static fn(?string $name): bool => $name !== null,
        );
        $casts = $renamed === [] ? null : $this->casts->of($analysis->project, $analysis->classes, $model->label);

        if ($casts === null) {
            return [];
        }

        $findings = [];

        foreach ($renamed as $old => $new) {
            // The new name has its cast, Eloquent gives it one, or an accessor makes the attribute, whatever is left on the old name.
            if (isset($casts->locations[$new]) || $this->castByEloquent($analysis, $model, $new) || $this->accessors->find($analysis->project, $analysis->classes, $model->label, $new) !== null) {
                continue;
            }

            $doubt = isset($casts->locations[$old]) || $casts->doubt !== null ? $this->columns->doubt($columns[$old]) ?? $this->doubt($analysis, $model, $old, $casts) : null;

            if ($doubt !== null) {
                $diagnostics->notChecked($columns[$old]->label, $doubt);
            } elseif (isset($casts->locations[$old])) {
                $findings[] = $this->finding($columns[$old], $old, $new, $casts);
            }
        }

        return $findings;
    }

    /**
     * Why Nexus cannot tell that the cast of the old name is one the new name misses: the
     * casts it cannot see first, then the cast itself, then the way the model reads its
     * attributes; null when it can, or when the old name has no cast.
     */
    private function doubt(AnalysisResult $analysis, Node $model, string $old, ModelCasts $casts): ?Doubt
    {
        $location = $casts->locations[$old] ?? null;

        if ($casts->doubt === null && $location === null) {
            return null;
        }

        // The get() of a cast class may build the attribute from other columns, whatever its name.
        $unread = array_find($casts->of($old), fn(string $cast): bool => ! $this->castTypes->readsOwnAttribute($analysis->classes, $cast));

        return $casts->doubtFor($old, $model->label)
            ?? ($unread === null ? null : new Doubt("Eloquent reads {$old} through the cast {$unread}, whose get() Nexus does not read.", $location))
            ?? $this->handling->doubt($analysis->classes, $model->label, AttributeAccess::Read);
    }

    /**
     * Whether Eloquent casts the column itself: the key, cast to its type when the model
     * increments; the timestamp columns, read as dates when the model uses timestamps; the soft
     * delete column, which SoftDeletes casts to a date.
     */
    private function castByEloquent(AnalysisResult $analysis, Node $model, string $name): bool
    {
        return $name === $this->eloquent->keyName($analysis->classes, $model->label)
            || array_key_exists($name, $this->timestamps->of($analysis->project, $analysis->classes, $model->label)->columns())
            || $name === $this->softDeletes->of($analysis->project, $analysis->classes, $model->label)->column;
    }

    /**
     * The finding names the class whose code holds the cast, not the model, so that models
     * sharing the cast and the table give one finding.
     */
    private function finding(Node $column, string $old, string $new, ModelCasts $casts): Finding
    {
        $cast = implode(' or ', $casts->of($old));
        $declaredBy = $casts->declaredBy[$old] ?? '';

        return new Finding(
            $this->name(),
            "{$column->label} {$declaredBy} {$old}",
            "{$column->label} is renamed to {$new}, but {$declaredBy} still casts {$old}, and {$new} has no cast: "
                . "Eloquent reads {$new} as the database returns it, without the cast {$cast}.",
            $casts->locations[$old],
            $column->location,
        );
    }
}
