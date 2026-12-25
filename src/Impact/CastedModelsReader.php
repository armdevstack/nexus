<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Graph\Graph;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\Casts;
use Nexus\Laravel\CastTypes;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Project\Project;

/**
 * Reads the casts of every model of a graph once, for the changes of an impact run to reach
 * the models through the enums and cast classes they name.
 */
final readonly class CastedModelsReader
{
    /**
     * @param Casts $casts reads the casts of one model
     * @param CastTypes $types tells which project classes a cast can name
     */
    public function __construct(
        private Casts $casts,
        private CastTypes $types,
    ) {}

    /**
     * Notes each model whose casts Nexus cannot all read, at the cast it cannot read: a change
     * in any enum or cast class of the project then reaches the model.
     */
    public function read(Graph $graph, ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): CastedModels
    {
        $byClass = [];
        $unread = [];

        foreach ($graph->nodes(NodeKind::Model) as $model) {
            $casts = $this->casts->of($project, $classes, $model->label);
            $doubt = $casts->anyDoubt($model->label);

            foreach ($this->declarations($classes, $casts->names()) as $class) {
                $byClass[$class][$model->id->value] = $model;
            }

            if ($doubt !== null) {
                $unread[] = $model;
                $diagnostics->notice("{$doubt->reason} A change in any enum or cast class of the project counts as reaching {$model->label}.", $doubt->location);
            }
        }

        return new CastedModels(
            array_map(array_values(...), $byClass),
            $unread,
            $unread === [] ? [] : $this->castable($classes),
        );
    }

    /**
     * @param list<string> $names the names the casts give
     *
     * @return list<string> those the project declares a class, interface, trait or enum under,
     *                      as the class index spells them
     */
    private function declarations(ClassIndex $classes, array $names): array
    {
        $declarations = array_map(static fn(string $name): ?string => $classes->declaration($name)?->name, $names);

        return array_values(array_unique(array_filter($declarations, static fn(?string $name): bool => $name !== null)));
    }

    /**
     * @return list<string> the project enums and classes a cast can name
     */
    private function castable(ClassIndex $classes): array
    {
        $castable = array_filter([...$classes->all(), ...$classes->enums()], fn(ClassInfo $class): bool => $this->types->isCastTarget($classes, $class->name));

        return array_values(array_map(static fn(ClassInfo $class): string => $class->name, $castable));
    }
}
