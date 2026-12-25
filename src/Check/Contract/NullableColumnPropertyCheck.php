<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Analysis\AnalysisResult;
use Nexus\Check\Check;
use Nexus\Check\Finding;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\ResourceAttributes;
use Nexus\Php\DocProperty;
use Override;

/**
 * The PHPDoc of a model, or of an API resource that reads it, must not declare a column the
 * migrations make nullable as never null. PHPStan and IDEs trust `@property string $summary`,
 * so they miss the code that breaks where the column is NULL: a method called on the
 * attribute, a typed parameter it is passed to. Eloquent reads a NULL column as null unless an
 * accessor or a cast class decides otherwise; an attribute with an accessor is left to the
 * accessor check, and one whose cast class Nexus does not read is not checked.
 */
final readonly class NullableColumnPropertyCheck implements Check
{
    /**
     * @param NullableColumns $columns gives the nullable columns of a model's table
     * @param NullablePropertyTags $tags holds the `@property` tags of a class against them
     * @param ResourceAttributes $resources tells which properties a resource reads from
     *                                      itself, and whether it reads the model another way
     */
    public function __construct(
        private NullableColumns $columns,
        private NullablePropertyTags $tags,
        private ResourceAttributes $resources,
    ) {}

    /**
     * The name findings and notices of this check carry.
     */
    #[Override]
    public function name(): string
    {
        return 'nullable-column-property';
    }

    /**
     * Looks at the PHPDoc type of every nullable column of every model's table, in the model
     * and in each resource that wraps it. A cast Nexus cannot read, or whose get() decides what
     * NULL reads as, is a notice: that column is not checked.
     */
    #[Override]
    public function check(AnalysisResult $analysis, DiagnosticScope $diagnostics): array
    {
        $findings = [];

        foreach ($analysis->graph->nodes(NodeKind::Model) as $model) {
            $verdicts = $this->tags->verdicts($analysis, $model, $model->label, $this->columns->of($analysis->graph, $model), null);
            array_push($findings, ...$this->report($verdicts, null, null, $diagnostics));
        }

        foreach ($analysis->graph->nodes(NodeKind::Resource) as $resource) {
            array_push($findings, ...$this->checkResource($analysis, $resource, $diagnostics));
        }

        return $findings;
    }

    /**
     * Holds the tags of the resource against the nullable columns of each model it wraps; a
     * property the resource declares itself is not the model's.
     *
     * @return list<Finding>
     */
    private function checkResource(AnalysisResult $analysis, Node $resource, DiagnosticScope $diagnostics): array
    {
        $own = array_flip($this->resources->ownProperties($analysis->classes, $resource->label));
        $findings = [];

        foreach ($analysis->graph->edgesFrom($resource->id, EdgeKind::Wraps) as $edge) {
            $model = $analysis->graph->node($edge->target);
            $columns = $model === null ? [] : array_diff_key($this->columns->of($analysis->graph, $model), $own);
            $unread = $columns === [] ? null : $this->resources->of($analysis->project, $analysis->classes, $resource->label)->doubt;
            $verdicts = $model === null ? [] : $this->tags->verdicts($analysis, $model, $resource->label, $columns, $unread);
            array_push($findings, ...$this->report($verdicts, $model, $resource, $diagnostics));
        }

        return $findings;
    }

    /**
     * Turns the verdicts into findings and notices.
     *
     * @param list<TagVerdict> $verdicts
     * @param Node|null $model the model a resource reads the attributes from; null for the
     *                         tags of a model
     * @param Node|null $resource the resource whose tags these are; null for a model
     *
     * @return list<Finding>
     */
    private function report(array $verdicts, ?Node $model, ?Node $resource, DiagnosticScope $diagnostics): array
    {
        $findings = [];

        foreach ($verdicts as $verdict) {
            if ($verdict->doubt !== null) {
                $diagnostics->notChecked($verdict->column->label, $verdict->doubt, $resource?->label);
            } elseif ($verdict->neverNull !== null) {
                $findings[] = $this->finding($verdict->column, $verdict->neverNull, $model);
            }
        }

        return $findings;
    }

    /**
     * The finding names the class that declares the tag, not the model, so that models sharing
     * the tag and the table give one finding; for a resource, it names the model read too.
     *
     * @param Node|null $model the model a resource reads the attribute from; null for the
     *                         tag of a model
     */
    private function finding(Node $column, DocProperty $property, ?Node $model): Finding
    {
        $read = $model === null ? '' : " for what it reads from {$model->label}";

        return new Finding(
            $this->name(),
            "{$column->label} {$property->declaredBy} \${$property->name}",
            "{$column->label} is nullable, but {$property->declaredBy} declares {$property->tag} {$property->type} \${$property->name}{$read}: "
                . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL.',
            $property->location,
            $column->location,
        );
    }
}
