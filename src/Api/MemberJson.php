<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\Accessors;
use Nexus\Laravel\DateMembers;
use Nexus\Laravel\EnumMembers;
use Nexus\Laravel\MemberValue;
use Nexus\Laravel\ModelRelations;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;

/**
 * Tells the JSON a property or a method of an attribute of a model gives, read as
 * `$post->status?->value` or `$post->created_at->toIso8601String()`, by the object Eloquent
 * casts the attribute to: what {@see DateMembers} tells of a date, the value or the name of a
 * case of an enum; a property of a relation to one model, as `$post->author->name`, by the
 * attribute of the related model; and a method of the collection a relation to many models
 * loads that tells of the collection alone, as `$post->comments->count()`. An attribute with
 * an accessor holds what the accessor returns, which this does not tell.
 */
final readonly class MemberJson
{
    /**
     * The methods of an Eloquent collection whose result tells of the collection alone,
     * lowercase => the JSON they give, never null: a relation to many models loads a
     * collection, empty when it finds none.
     */
    private const array COLLECTION_METHODS = [
        'count' => ScalarValue::Integer,
        'isempty' => ScalarValue::Boolean,
        'isnotempty' => ScalarValue::Boolean,
        'contains' => ScalarValue::Boolean,
    ];

    /**
     * @param Accessors $accessors finds the accessor of the attribute
     * @param StoredJson $stored tells the object the attribute holds
     * @param DateMembers $dates tells the JSON the members of a date give
     * @param EnumMembers $enums tells the JSON the properties of a case of an enum give
     * @param ModelRelations $relations finds the relation of the attribute
     * @param AttributeJson $attributes tells the JSON of an attribute of the related model
     */
    public function __construct(
        private Accessors $accessors,
        private StoredJson $stored,
        private DateMembers $dates,
        private EnumMembers $enums,
        private ModelRelations $relations,
        private AttributeJson $attributes,
    ) {}

    /**
     * The JSON the member gives, null among it where the attribute may be null and the code
     * reads the member with `?->`, or reads a property, which PHP gives as null of null; a
     * method called on null throws, so it gives no JSON.
     *
     * @param ModelFactsLookup $facts the facts of the models relations load
     */
    public function of(AnalysisResult $analysis, ModelFacts $model, MemberValue $member, ModelFactsLookup $facts): TypedValue
    {
        $attribute = $member->attribute->name;
        $accessor = $this->accessors->find($analysis->project, $analysis->classes, $model->model, $attribute);
        $object = $accessor === null ? $this->stored->objectOf($analysis->classes, $model, $attribute) : null;
        $json = $object === null ? null : $this->json($object, $member);
        $related = $accessor === null && $object === null ? $this->related($analysis, $model, $member, $facts) : null;

        if ($related !== null) {
            return $related;
        }

        if ($object === null || $json === null) {
            return new TypedValue(new UnknownValue(), [new Doubt("Nexus cannot tell the JSON {$member->member} gives of the attribute {$attribute} of {$model->model}.", $model->location)]);
        }

        $null = $object->nullable && ($member->isNullsafe || ! $member->isCall);

        return new TypedValue(UnionValue::of($json, ...($null ? [ScalarValue::Null] : [])));
    }

    /**
     * @return TypedValue|null what the member of the relation the attribute loads gives: a
     *                         property of the model a relation to one model loads, as that
     *                         attribute of the related model gives it, or null where it loads
     *                         none, and a method of the collection a relation to many models
     *                         loads, as {@see self::COLLECTION_METHODS} tells it; null for
     *                         any other member, an attribute that is no relation, and a
     *                         related model Nexus does not know
     */
    private function related(AnalysisResult $analysis, ModelFacts $model, MemberValue $member, ModelFactsLookup $facts): ?TypedValue
    {
        $relation = $this->relations->of($analysis->classes, $model->model, $member->attribute->name);
        $collected = $relation !== null && ! $relation->one && $member->isCall ? self::COLLECTION_METHODS[strtolower($member->member)] ?? null : null;
        $related = $relation !== null && $relation->one && ! $member->isCall ? $facts->of($relation->related) : null;

        if ($collected !== null) {
            return new TypedValue($collected);
        }

        if ($related === null) {
            return null;
        }

        $value = $this->attributes->of($analysis, $related, $member->member);

        return new TypedValue(UnionValue::of($value->value, ScalarValue::Null), $value->doubts);
    }

    /**
     * @return ScalarValue|null the JSON of the member of the object, never null; null for a
     *                          member Nexus does not know
     */
    private function json(StoredObject $object, MemberValue $member): ?ScalarValue
    {
        if ($object->enum === null) {
            return $this->dates->json($member->member, $member->isCall);
        }

        return $member->isCall ? null : $this->enums->json($member->member, $object->backing);
    }
}
