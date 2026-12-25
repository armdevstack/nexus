<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Php\KnownValues;
use Nexus\Project\Project;

/**
 * Reads the defaults a model gives in its `defaults()` method, which Eloquent merges into the
 * attributes of every new model when the model, a parent or a trait uses the
 * HasDefaultAttributes trait (HasAttributes::mergeDefaultAttributes()), read from the source
 * without running it.
 */
final readonly class AttributeDefaults
{
    private const string TRAIT = 'Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes';

    /**
     * @param PropertyAttributes $properties reads an array of attributes the way `$attributes`
     *                                       lists them
     * @param ClassSource $source reads the declarations of the model, its traits and parents
     */
    public function __construct(
        private PropertyAttributes $properties,
        private ClassSource $source,
    ) {}

    /**
     * The attributes the `defaults()` the model runs gives a default, as the keys of the array
     * it returns; none when the model does not use HasDefaultAttributes or runs the trait's own
     * method, which gives none. A method Nexus cannot read is a doubt.
     */
    public function returned(Project $project, ClassIndex $classes, string $model): NamedAttributes
    {
        $part = array_any($classes->parts($model), static fn(ClassInfo $part): bool => $part->usesTrait(self::TRAIT))
            ? $classes->declaringPart($model, 'defaults')
            : null;
        $method = $part === null ? null : $this->source->method($project, $part, 'defaults');

        if ($part === null) {
            return new NamedAttributes();
        }

        $location = $part->methodLocation('defaults') ?? $part->location;
        $declaration = $method === null ? null : $this->source->declaration($project, $part);
        $listed = $method === null || $declaration === null
            ? null
            : $this->properties->listed(Ast::returnedAtEnd($method), KnownValues::in($declaration), AttributeProperty::Defaults, $part, $location);

        return $listed ?? new NamedAttributes(
            doubt: new Doubt("Cannot read what {$part->name}::defaults() returns: Nexus reads a method whose only return, at its end, gives an array with string keys.", $location),
        );
    }
}
