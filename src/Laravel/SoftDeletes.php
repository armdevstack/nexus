<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\KnownValues;
use Nexus\Project\Project;

/**
 * Reads the column a soft deleting model filters every query on, as the SoftDeletes trait
 * decides it: the `DELETED_AT` constant of the model, else `deleted_at`.
 */
final readonly class SoftDeletes
{
    private const string TRAIT = 'illuminate\database\eloquent\softdeletes';

    /**
     * @param ClassSource $source reads the declarations of the model, its traits and parents
     */
    public function __construct(
        private ClassSource $source,
    ) {}

    /**
     * The soft delete column of the model; none when neither the model, a parent nor a trait
     * of the project they use uses SoftDeletes. A constant the source does not spell out as a
     * string is a doubt, given with the default column.
     */
    public function of(Project $project, ClassIndex $classes, string $model): ModelSoftDeletes
    {
        $parts = $classes->parts($model);
        $uses = static fn(ClassInfo $part): bool => $part->usesTrait(self::TRAIT);

        if (! array_any($parts, $uses)) {
            return new ModelSoftDeletes();
        }

        foreach ($parts as $part) {
            $declaration = $this->source->declaration($project, $part);
            $value = $declaration === null ? null : Ast::constantValue($declaration, 'DELETED_AT');

            if ($declaration === null) {
                return new ModelSoftDeletes('deleted_at', new Doubt("Cannot read {$part->name}, which may name the soft delete column of the model.", $part->location));
            }

            if ($value !== null) {
                $column = KnownValues::in($declaration)->string($value);

                return $column === null
                    ? new ModelSoftDeletes('deleted_at', new Doubt("Cannot read the constant {$part->name}::DELETED_AT: Nexus reads a string.", new SourceLocation($part->location->file, $value->getStartLine())))
                    : new ModelSoftDeletes($column);
            }
        }

        return new ModelSoftDeletes('deleted_at');
    }
}
