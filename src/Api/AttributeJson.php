<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\Accessor;
use Nexus\Laravel\Accessors;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ModelRelation;
use Nexus\Laravel\ModelRelations;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\TypeJson;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;
use Nexus\Php\ClassIndex;

/**
 * Tells the JSON an attribute of a model gives, read as `$post->title`, as
 * Model::getAttribute() decides it: the value its accessor returns, else what its table
 * stores, else the model or models of its relation, else null, as for an attribute the model
 * lacks.
 */
final readonly class AttributeJson
{
    /**
     * @param Accessors $accessors finds the accessor of the attribute
     * @param TypeJson $types tells the JSON of the type an accessor returns
     * @param StoredJson $stored tells the JSON of what the table stores
     * @param ModelRelations $relations finds the relation of the attribute
     */
    public function __construct(
        private Accessors $accessors,
        private TypeJson $types,
        private StoredJson $stored,
        private ModelRelations $relations,
    ) {}

    /**
     * The JSON of the attribute of the model, with why Nexus cannot tell it more closely.
     */
    public function of(AnalysisResult $analysis, ModelFacts $model, string $attribute): TypedValue
    {
        $accessor = $this->accessors->find($analysis->project, $analysis->classes, $model->model, $attribute);

        if ($accessor !== null) {
            return $this->returned($analysis->classes, $accessor);
        }

        $stored = $this->stored->of($analysis->classes, $model, $attribute);

        if ($stored !== null) {
            return $stored;
        }

        $relation = $this->relations->of($analysis->classes, $model->model, $attribute);

        return $relation === null ? new TypedValue(ScalarValue::Null) : self::related($relation);
    }

    /**
     * The JSON of the type the accessor declares it returns.
     */
    private function returned(ClassIndex $classes, Accessor $accessor): TypedValue
    {
        $value = $accessor->returns === null ? new UnknownValue() : $this->types->of($classes, $accessor->returns);

        return match (true) {
            $accessor->returns === null => new TypedValue($value, [new Doubt("{$accessor->method} declares no type for the value it returns, so Nexus cannot tell its JSON.", $accessor->location)]),
            $value instanceof UnknownValue => new TypedValue($value, [new Doubt("Nexus cannot tell the JSON of the type {$accessor->method} returns.", $accessor->location)]),
            default => new TypedValue($value),
        };
    }

    /**
     * The JSON of what the relation loads: the related model, or null when there is none, for
     * a relation to one model; a list of them for a relation to many.
     */
    private static function related(ModelRelation $relation): TypedValue
    {
        $object = new ObjectValue(doubt: new Doubt("Nexus does not tell the fields of the JSON of {$relation->related}, which the relation loads."));

        return new TypedValue($relation->one ? UnionValue::of($object, ScalarValue::Null) : new ListValue($object));
    }
}
