<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\AttributeValue;
use Nexus\Laravel\ModelRelations;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\RelatedValue;
use Nexus\Laravel\UnknownValue;

/**
 * Tells the JSON of what the models a relation of a model loads give: a related model, or an
 * attribute of one as the related model types it, and whether the attribute loads the
 * collection of models a chain of collection methods turns into a list.
 */
final readonly class RelatedJson
{
    /**
     * @param ModelRelations $relations finds the relation of the attribute
     * @param AttributeJson $attributes tells the JSON of an attribute of the related model
     */
    public function __construct(
        private ModelRelations $relations,
        private AttributeJson $attributes,
    ) {}

    /**
     * The JSON of a related model, an object whose fields Nexus does not tell, or of an
     * attribute of one, as that attribute of the related model gives it; never null, as each
     * model a collection holds is there. An attribute that is no relation, and a related model
     * Nexus does not know, give a value Nexus cannot tell, with why.
     *
     * @param ModelFactsLookup $facts the facts of the models relations load
     */
    public function of(AnalysisResult $analysis, ModelFacts $model, RelatedValue $value, ModelFactsLookup $facts): TypedValue
    {
        $relation = $this->relations->of($analysis->classes, $model->model, $value->relation->name);
        $related = $relation === null || $value->attribute === null ? null : $facts->of($relation->related);

        return match (true) {
            $relation === null => new TypedValue(new UnknownValue(), [self::noRelation($model, $value->relation)]),
            $value->attribute === null => new TypedValue(new ObjectValue(doubt: new Doubt("Nexus does not tell the fields of the JSON of {$relation->related}, which the relation loads."))),
            $related === null => new TypedValue(new UnknownValue(), [new Doubt("Nexus does not know the model {$relation->related}, whose attribute {$value->attribute} the relation {$value->relation->name} of {$model->model} loads.", $model->location)]),
            default => $this->attributes->of($analysis, $related, $value->attribute),
        };
    }

    /**
     * @return Doubt|null why a chain of collection methods that starts at the attribute gives
     *                    no list Nexus tells: the attribute is no relation to many models;
     *                    null when it is one
     */
    public function notMany(AnalysisResult $analysis, ModelFacts $model, AttributeValue $relation): ?Doubt
    {
        $found = $this->relations->of($analysis->classes, $model->model, $relation->name);

        return match (true) {
            $found === null => self::noRelation($model, $relation),
            $found->one => new Doubt("The relation {$relation->name} of {$model->model} loads one model, not a collection, so Nexus cannot tell the JSON collection methods give of it.", $model->location),
            default => null,
        };
    }

    private static function noRelation(ModelFacts $model, AttributeValue $relation): Doubt
    {
        return new Doubt("{$relation->name} is no relation of {$model->model} Nexus reads, so it cannot tell the JSON of the models it loads.", $model->location);
    }
}
