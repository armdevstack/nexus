<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;
use Nexus\Laravel\ResourceValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;

/**
 * Tells how the JSON a value gives after a change fits the JSON it gave before, for a client
 * written against the contract before: each side read with the contract of its own commit,
 * which tells the JSON of the resources it nests.
 */
final readonly class JsonFits
{
    /**
     * @param ApiContract $before the contract the values before the change belong to
     * @param ApiContract $after the contract the values after it belong to
     */
    public function __construct(
        private ApiContract $before,
        private ApiContract $after,
    ) {}

    /**
     * How the JSON the value gives after fits what it gave before: a value that could be
     * anything before takes anything, and Nexus cannot tell of a value it cannot tell after. A
     * nested resource gives the JSON of its class, which its own contract answers for where
     * the class stays the same. Every member of a union after must fit a member of the union
     * before; an integer fits a number; a list fits by its items; an object fits where each
     * field it always had, it still always has, each field fits, and the fields it adds are
     * left to the client to ignore, but for an object that had no field, which PHP writes as
     * `[]` alone, and takes no field without turning into a JSON object.
     */
    public function fit(FieldValue $before, FieldValue $after): JsonFit
    {
        return $this->fits($before, $after, []);
    }

    /**
     * @param array<string, true> $compared the pairs of resource classes, as `before|after`,
     *                                      whose JSON is being compared further up, which fit
     *                                      but for their shape
     */
    private function fits(FieldValue $before, FieldValue $after, array $compared): JsonFit
    {
        return match (true) {
            $before instanceof UnknownValue => JsonFit::Fits,
            $after instanceof UnknownValue => JsonFit::Untold,
            $before instanceof ResourceValue && $after instanceof ResourceValue => $this->resources($before, $after, $compared),
            $before instanceof ResourceValue => $this->fits(self::json($before, $this->before), $after, $compared),
            $after instanceof ResourceValue => $this->fits($before, self::json($after, $this->after), $compared),
            $after instanceof UnionValue => JsonFit::all(...array_map(fn(FieldValue $member): JsonFit => $this->fits($before, $member, $compared), $after->members)),
            $before instanceof UnionValue => JsonFit::any(...array_map(fn(FieldValue $member): JsonFit => $this->fits($member, $after, $compared), $before->members)),
            self::isEmptyArray($before) => self::isEmptyArray($after) ? JsonFit::Fits : JsonFit::Breaks,
            self::isEmptyArray($after) => self::takesEmptyArray($before) ? JsonFit::Fits : JsonFit::Breaks,
            $before instanceof ScalarValue && $after instanceof ScalarValue => self::scalar($before, $after),
            $before instanceof ListValue && $after instanceof ListValue => $this->fits($before->items, $after->items, $compared),
            $before instanceof ObjectValue && $after instanceof ObjectValue => $this->object($before, $after, $compared),
            default => JsonFit::Breaks,
        };
    }

    /**
     * Two resources: of one class, or of two already compared further up, by their shape
     * alone; else by the JSON of their classes.
     *
     * @param array<string, true> $compared
     */
    private function resources(ResourceValue $before, ResourceValue $after, array $compared): JsonFit
    {
        $pair = "{$before->class}|{$after->class}";

        if ($before->class === $after->class || isset($compared[$pair])) {
            return match (true) {
                $before->collection !== $after->collection => JsonFit::Breaks,
                $after->givesNull() && !$before->givesNull() => JsonFit::Breaks,
                default => JsonFit::Fits,
            };
        }

        return $this->fits(self::json($before, $this->before), self::json($after, $this->after), [...$compared, $pair => true]);
    }

    /**
     * The JSON a resource gives by the contract: that of its class, a list of it for a
     * collection, or null too where what it wraps may be null. A class with no JSON in the
     * contract gives JSON Nexus cannot tell.
     */
    private static function json(ResourceValue $resource, ApiContract $contract): FieldValue
    {
        $json = $contract->resources[$resource->class]->value ?? new UnknownValue();

        return match (true) {
            $resource->collection => new ListValue($json),
            $resource->givesNull() => UnionValue::of($json, ScalarValue::Null),
            default => $json,
        };
    }

    /**
     * Whether the value is `[]` and nothing else: an object with no field, which PHP writes
     * as an empty array.
     */
    private static function isEmptyArray(FieldValue $value): bool
    {
        return $value instanceof ObjectValue && $value->fields === [] && $value->doubt === null;
    }

    /**
     * Whether the value may be `[]`: an empty list, or an object that may go without every
     * field.
     */
    private static function takesEmptyArray(FieldValue $value): bool
    {
        return $value instanceof ListValue
            || ($value instanceof ObjectValue && array_all($value->fields, static fn(ResourceField $field): bool => $field->optional));
    }

    private static function scalar(ScalarValue $before, ScalarValue $after): JsonFit
    {
        return $before === $after || ($before === ScalarValue::Number && $after === ScalarValue::Integer) ? JsonFit::Fits : JsonFit::Breaks;
    }

    /**
     * @param array<string, true> $compared
     */
    private function object(ObjectValue $before, ObjectValue $after, array $compared): JsonFit
    {
        return JsonFit::all(...array_map(
            fn(ResourceField $field): JsonFit => $this->field($field, $after->field($field->name), $compared),
            $before->fields,
        ));
    }

    /**
     * A field before against the field of its name after: one the JSON always had must still
     * always be there, and its value fit.
     *
     * @param array<string, true> $compared
     */
    private function field(ResourceField $before, ?ResourceField $after, array $compared): JsonFit
    {
        return match (true) {
            $after === null => $before->optional ? JsonFit::Fits : JsonFit::Breaks,
            $after->optional && !$before->optional => JsonFit::Breaks,
            default => $this->fits($before->value, $after->value, $compared),
        };
    }
}
