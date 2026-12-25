<?php

declare(strict_types=1);

namespace Nexus\Check\Contract;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Node;
use Nexus\Laravel\Accessors;
use Nexus\Laravel\AttributeAccess;
use Nexus\Laravel\AttributeHandling;
use Nexus\Laravel\Casts;
use Nexus\Laravel\CastTypes;
use Nexus\Laravel\ModelCasts;
use Nexus\Php\ClassDocProperties;
use Nexus\Php\DocProperties;
use Nexus\Php\DocProperty;

/**
 * Holds the `@property` tags of a class that reads the attributes of a model against the
 * nullable columns of the model's table: the model itself, or an API resource that wraps it.
 * Eloquent reads a NULL column as null unless an accessor or a cast class decides otherwise;
 * an attribute with an accessor is left to the accessor check, and one whose cast Nexus cannot
 * read, or whose model reads attributes its own way, is a notice.
 */
final readonly class NullablePropertyTags
{
    /**
     * @param NullableColumns $columns tells whether a column may not be nullable any more
     * @param DocProperties $properties reads the `@property` tags of a class, its traits and
     *                                  parents
     * @param Accessors $accessors finds the accessor Eloquent calls for a column
     * @param Casts $casts reads the casts of a model
     * @param CastTypes $castTypes tells which casts read NULL as null
     * @param AttributeHandling $handling tells whether the model reads its attributes the way
     *                                    Nexus follows
     */
    public function __construct(
        private NullableColumns $columns,
        private DocProperties $properties,
        private Accessors $accessors,
        private Casts $casts,
        private CastTypes $castTypes,
        private AttributeHandling $handling,
    ) {}

    /**
     * What the tags of the class say about each nullable column of the model's table: the tag
     * that declares it never null, or why Nexus cannot tell. A column no tag declares never
     * null, or that an accessor reads, gives no verdict.
     *
     * @param Node $model the model whose table and attributes the tags describe
     * @param string $class the class whose tags are read: the model, or a resource
     * @param array<string, Node> $columns the nullable columns of the model's table, by name
     * @param Doubt|null $unread why the class may read the attributes another way, such as a
     *                           resource that passes reads on its own way
     *
     * @return list<TagVerdict>
     */
    public function verdicts(AnalysisResult $analysis, Node $model, string $class, array $columns, ?Doubt $unread): array
    {
        $properties = $columns === [] ? new ClassDocProperties() : $this->properties->of($analysis->project, $analysis->classes, $class);
        $reading = $columns === [] ? null : $this->handling->doubt($analysis->classes, $model->label, AttributeAccess::Read);
        $casts = null;
        $verdicts = [];

        foreach ($columns as $name => $column) {
            $property = $properties->find($name);

            if (! $this->mayDeclareNeverNull($property, $properties) || $this->accessors->find($analysis->project, $analysis->classes, $model->label, $name) !== null) {
                continue;
            }

            $doubt = match (true) {
                $properties->doubt !== null => $properties->doubt,
                $property?->allowsNull === null => new Doubt(
                    "Nexus cannot tell whether {$property?->type}, which {$property?->declaredBy} declares for \${$name}, includes null: "
                        . 'a type alias, a template, a constant or an offset decides it.',
                    $property?->location,
                ),
                default => $this->columns->doubt($column) ?? $unread ?? $reading ?? $this->castDoubt($analysis, $model, $name, $property, $casts ??= $this->casts->of($analysis->project, $analysis->classes, $model->label)),
            };

            $verdicts[] = $doubt === null ? new TagVerdict($column, $property) : new TagVerdict($column, doubt: $doubt);
        }

        return $verdicts;
    }

    /**
     * Whether the property is declared never null, or may be: with a type Nexus cannot tell
     * about, or in a doc comment it could not read.
     */
    private function mayDeclareNeverNull(?DocProperty $property, ClassDocProperties $properties): bool
    {
        return $properties->doubt !== null || ($property?->type !== null && $property->allowsNull !== true);
    }

    /**
     * Why Nexus cannot tell that the attribute reads NULL as null: casts it cannot read, or a
     * cast whose get() decides it, reported at the tag; null when it can.
     */
    private function castDoubt(AnalysisResult $analysis, Node $model, string $name, ?DocProperty $property, ModelCasts $casts): ?Doubt
    {
        $doubt = $casts->doubtFor($name, $model->label);

        if ($doubt !== null) {
            return $doubt;
        }

        foreach ($casts->of($name) as $cast) {
            $reason = $this->castTypes->doubt($analysis->classes, $cast);

            if ($reason !== null) {
                return new Doubt($reason, $property?->location);
            }
        }

        return null;
    }
}
