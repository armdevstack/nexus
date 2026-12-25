<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Analysis\AnalysisResult;
use Nexus\Check\Check;
use Nexus\Check\Finding;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\AttributeDefaults;
use Nexus\Laravel\AttributeHandling;
use Nexus\Laravel\AttributeProperty;
use Nexus\Laravel\NamedAttribute;
use Nexus\Laravel\PropertyAttributes;
use Override;

/**
 * A model must not give a default value to a column a migration dropped or renamed. Every new
 * model starts with the attributes of `$attributes`, and those of `defaults()` where it uses
 * HasDefaultAttributes, and inserts them, so saving one fails on the missing column, wherever
 * the model is created.
 */
final readonly class DroppedColumnDefaultCheck implements Check
{
    /**
     * @param DroppedColumns $columns gives the dropped columns of a model's table
     * @param PropertyAttributes $properties reads the attributes `$attributes` gives a default
     * @param AttributeDefaults $defaults reads the attributes `defaults()` gives a default
     * @param AttributeHandling $handling tells whether the model inserts its attributes the
     *                                    way Nexus follows
     */
    public function __construct(
        private DroppedColumns $columns,
        private PropertyAttributes $properties,
        private AttributeDefaults $defaults,
        private AttributeHandling $handling,
    ) {}

    /**
     * The name findings and notices of this check carry.
     */
    #[Override]
    public function name(): string
    {
        return 'dropped-column-default';
    }

    /**
     * Looks up every dropped column of every model's table among the attributes the model
     * gives a default. Defaults Nexus cannot read, and those of a model that may insert its
     * attributes another way, are notices.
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

        if ($columns === []) {
            return [];
        }

        // Where the defaults are given => what they are.
        $lists = [
            '$attributes' => $this->properties->declared($analysis->project, $analysis->classes, $model->label, AttributeProperty::Defaults),
            'defaults()' => $this->defaults->returned($analysis->project, $analysis->classes, $model->label),
        ];
        $all = $lists['$attributes']->followedBy($lists['defaults()']);

        if ($all->doubt !== null) {
            // A key Nexus cannot read may name any dropped column the readable ones do not.
            foreach ($all->unlisted($columns) as $column) {
                $diagnostics->notChecked($column->label, $all->doubt);
            }
        }

        $dropped = static fn(NamedAttribute $name): bool => isset($columns[$name->column()]);
        $inserting = array_any($all->names, $dropped) ? $this->handling->doubt($analysis->classes, $model->label, AttributeAccess::Insert) : null;
        $findings = [];

        foreach ($lists as $where => $defaults) {
            foreach (array_filter($defaults->names, $dropped) as $name) {
                $column = $columns[$name->column()];
                $doubt = $this->columns->doubt($column) ?? $inserting;

                if ($doubt !== null) {
                    $diagnostics->notChecked($column->label, $doubt);
                } else {
                    $findings[] = $this->finding($columns, $column, $name, $where);
                }
            }
        }

        return $findings;
    }

    /**
     * @param array<string, Node> $columns the dropped columns of the table
     * @param string $where where the model gives the default: `$attributes` or `defaults()`
     */
    private function finding(array $columns, Node $column, NamedAttribute $name, string $where): Finding
    {
        return new Finding(
            $this->name(),
            "{$column->label} {$name->declaredBy} {$name->name} {$where}",
            "{$column->label} is {$this->columns->change($columns, $column)}, but {$name->declaredBy} gives {$name->name} a default in {$where}: "
                . 'every new model starts with it, and saving one then fails on the missing column.',
            $name->location,
            $column->location,
        );
    }
}
