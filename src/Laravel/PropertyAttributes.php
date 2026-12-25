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
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;

/**
 * Reads the attributes a model lists in a property, such as `$fillable` or `$attributes`, as
 * PHP gives the model the property: the default of the nearest class of the lineage that
 * declares it, read from the source without running it.
 */
final readonly class PropertyAttributes
{
    /**
     * @param ClassSource $source reads the declarations of the model, its traits and parents
     */
    public function __construct(
        private ClassSource $source,
    ) {}

    /**
     * The attributes the property lists as the nearest class of the lineage that declares it,
     * in its body or a trait, sets its default. An entry Nexus cannot read is a doubt.
     */
    public function declared(Project $project, ClassIndex $classes, string $model, AttributeProperty $property): NamedAttributes
    {
        $part = array_find(
            $classes->parts($model),
            static fn(ClassInfo $part): bool => $part->property($property->value) !== null,
        );
        $declared = $part?->property($property->value);

        if ($part === null || $declared === null) {
            return new NamedAttributes();
        }

        $location = new SourceLocation($part->location->file, $declared->line);
        $declaration = $this->source->declaration($project, $part);
        $names = $declaration === null ? null : $this->listed(Ast::propertyDefault($declaration, $property->value), KnownValues::in($declaration), $property, $part, $location);

        return $names ?? new NamedAttributes(
            doubt: new Doubt("Cannot read the \${$property->value} of {$part->name}: Nexus reads {$property->form()}.", $location),
        );
    }

    /**
     * The attributes an array lists the way the property does, each at the line of its entry
     * when the array is written in place, else at the given location.
     *
     * @param ClassInfo $part the class or trait whose code holds the array
     *
     * @return NamedAttributes|null null when Nexus cannot read an entry
     */
    public function listed(?Expr $expression, KnownValues $values, AttributeProperty $property, ClassInfo $part, SourceLocation $location): ?NamedAttributes
    {
        $array = $values->resolve($expression);

        if (! $array instanceof Array_) {
            return null;
        }

        $names = [];

        foreach ($array->items as $item) {
            $entry = $property->names($item, $values);
            $line = $array === $expression ? new SourceLocation($location->file, $item->getStartLine()) : $location;

            if ($entry === null) {
                return null;
            }

            foreach ($entry as $name) {
                $names[$name] ??= new NamedAttribute($name, $part->name, $line);
            }
        }

        return new NamedAttributes($names);
    }
}
