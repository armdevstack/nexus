<?php

declare(strict_types=1);

namespace Nexus\Api;

use Closure;
use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\AttributeValue;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\MemberValue;
use Nexus\Laravel\NotNullValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\RelatedListValue;
use Nexus\Laravel\RelatedValue;
use Nexus\Laravel\ResourceField;
use Nexus\Laravel\ResourceFields;
use Nexus\Laravel\ResourceValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;

/**
 * Tells the JSON an API resource gives: the fields `Laravel\ResourceFields` reads, each
 * attribute of the model typed by {@see AttributeJson}, one of the types of each model the
 * resource may wrap. A resource the field holds stays one, typed by its own JSON, with what
 * it wraps typed: it gives null when that is null. What the models a relation loads give is
 * typed by {@see RelatedJson}.
 */
final readonly class ResourceJson
{
    /**
     * @param ResourceFields $fields reads the fields of the JSON of the resource
     * @param AttributeJson $attributes tells the JSON of an attribute of a model
     * @param MemberJson $members tells the JSON of a property or a method of one
     * @param RelatedJson $related tells the JSON of what the models a relation loads give
     */
    public function __construct(
        private ResourceFields $fields,
        private AttributeJson $attributes,
        private MemberJson $members,
        private RelatedJson $related,
    ) {}

    /**
     * The JSON of the resource, an object, with each doubt of its fields.
     *
     * @param list<ModelFacts> $models the models the resource may wrap
     * @param ModelFactsLookup $facts the facts of the other models, which relations load
     */
    public function of(AnalysisResult $analysis, string $resource, array $models, ModelFactsLookup $facts): TypedValue
    {
        $object = $this->fields->of($analysis->project, $analysis->classes, $resource);
        $unwrapped = $models === [] ? new Doubt("Nexus does not know the model {$resource} wraps, so it cannot tell the JSON of its attributes.") : null;

        return $this->typed($analysis, $object, $models, $unwrapped, $facts);
    }

    /**
     * @param list<ModelFacts> $models
     * @param Doubt|null $unwrapped why an attribute is a value Nexus cannot tell, when the
     *                              resource wraps no model it knows
     */
    private function typed(AnalysisResult $analysis, FieldValue $value, array $models, ?Doubt $unwrapped, ModelFactsLookup $facts): TypedValue
    {
        $typed = fn(FieldValue $value): TypedValue => $this->typed($analysis, $value, $models, $unwrapped, $facts);

        return match (true) {
            $value instanceof AttributeValue => self::ofEach($models, $unwrapped, fn(ModelFacts $model): TypedValue => $this->attributes->of($analysis, $model, $value->name)),
            $value instanceof MemberValue => self::ofEach($models, $unwrapped, fn(ModelFacts $model): TypedValue => $this->members->of($analysis, $model, $value, $facts)),
            $value instanceof RelatedValue => self::ofEach($models, $unwrapped, fn(ModelFacts $model): TypedValue => $this->related->of($analysis, $model, $value, $facts)),
            $value instanceof RelatedListValue => self::ofEach($models, $unwrapped, fn(ModelFacts $model): TypedValue => self::relatedList($this->related->notMany($analysis, $model, $value->relation), $typed($value->items))),
            $value instanceof NotNullValue => self::notNull($typed($value->value)),
            $value instanceof ResourceValue => self::resource($value, $typed($value->wraps)),
            $value instanceof ObjectValue => self::object($value, array_map(static fn(ResourceField $field): TypedValue => $typed($field->value), $value->fields)),
            $value instanceof ListValue => self::list($typed($value->items)),
            $value instanceof UnionValue => TypedValue::either(...array_map($typed, $value->members)),
            default => new TypedValue($value),
        };
    }

    /**
     * @param list<ModelFacts> $models
     * @param Doubt|null $unwrapped why the value is one Nexus cannot tell, when the resource
     *                              wraps no model it knows
     * @param Closure(ModelFacts): TypedValue $typed the value of a model
     *
     * @return TypedValue the value of one of the models
     */
    private static function ofEach(array $models, ?Doubt $unwrapped, Closure $typed): TypedValue
    {
        return $unwrapped !== null ? new TypedValue(new UnknownValue(), [$unwrapped]) : TypedValue::either(...array_map($typed, $models));
    }

    /**
     * The value but null, with its doubts.
     */
    private static function notNull(TypedValue $value): TypedValue
    {
        return new TypedValue(self::withoutNull($value->value), $value->doubts);
    }

    /**
     * The value but null, as `??` and `whenNotNull()` give it: each member of a union but
     * null, and a resource of what it wraps but null, which gives no null itself.
     */
    private static function withoutNull(FieldValue $value): FieldValue
    {
        return match (true) {
            $value instanceof UnionValue => UnionValue::of(...array_map(
                self::withoutNull(...),
                array_values(array_filter($value->members, static fn(FieldValue $member): bool => $member !== ScalarValue::Null)),
            )),
            $value instanceof ResourceValue => new ResourceValue($value->class, $value->collection, self::withoutNull($value->wraps)),
            default => $value,
        };
    }

    private static function resource(ResourceValue $resource, TypedValue $wraps): TypedValue
    {
        return new TypedValue(new ResourceValue($resource->class, $resource->collection, $wraps->value), $wraps->doubts);
    }

    /**
     * @param list<TypedValue> $values the JSON of each field, in order
     */
    private static function object(ObjectValue $object, array $values): TypedValue
    {
        $fields = array_map(
            static fn(ResourceField $field, TypedValue $value): ResourceField => new ResourceField($field->name, $value->value, $field->optional, $field->location),
            $object->fields,
            $values,
        );

        return new TypedValue(new ObjectValue($fields, $object->doubt), [...($object->doubt === null ? [] : [$object->doubt])])
            ->withDoubts(...array_merge(...array_map(static fn(TypedValue $value): array => $value->doubts, $values)));
    }

    private static function list(TypedValue $items): TypedValue
    {
        return new TypedValue(new ListValue($items->value), $items->doubts);
    }

    /**
     * @param Doubt|null $notMany why the relation loads no collection of models, so that Nexus
     *                            cannot tell the JSON its collection methods give
     *
     * @return TypedValue the list of the items, where the relation loads a collection
     */
    private static function relatedList(?Doubt $notMany, TypedValue $items): TypedValue
    {
        return $notMany === null ? self::list($items) : new TypedValue(new UnknownValue(), [$notMany]);
    }
}
