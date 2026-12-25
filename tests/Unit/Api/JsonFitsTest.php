<?php

declare(strict_types=1);

use Nexus\Api\ApiContract;
use Nexus\Api\JsonFit;
use Nexus\Api\JsonFits;
use Nexus\Api\TypedValue;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;
use Nexus\Laravel\ResourceValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;

/**
 * JSON the value gives, enough of it to find what a value that does not fit gives: a sample
 * of each scalar, both an integer and a fraction for a number, an empty list and a list of
 * each item, and an object with every field, then with each field's every sample, without
 * the fields it may lack, as `[]` where it may lack them all, and with a field of its own
 * where it may have others. A value Nexus cannot tell gives an object no contract names.
 *
 * @return list<mixed>
 */
function jsonSamples(FieldValue $value, ApiContract $contract): array
{
    return match (true) {
        $value === ScalarValue::String => ['text'],
        $value === ScalarValue::Integer => [1],
        $value === ScalarValue::Number => [1, 1.5],
        $value === ScalarValue::Boolean => [true],
        $value === ScalarValue::Null => [null],
        $value instanceof UnionValue => array_merge(...array_map(static fn(FieldValue $member): array => jsonSamples($member, $contract), $value->members)),
        $value instanceof ListValue => [[], ...array_map(static fn(mixed $item): array => [$item], jsonSamples($value->items, $contract))],
        $value instanceof ObjectValue => objectSamples($value, $contract),
        $value instanceof ResourceValue => jsonSamples(match (true) {
            $value->collection => new ListValue($contract->resources[$value->class]->value),
            $value->givesNull() => UnionValue::of($contract->resources[$value->class]->value, ScalarValue::Null),
            default => $contract->resources[$value->class]->value,
        }, $contract),
        default => [(object) ['anything' => true]],
    };
}

/**
 * @return list<mixed>
 */
function objectSamples(ObjectValue $object, ApiContract $contract): array
{
    $samples = array_combine($object->names(), array_map(static fn(ResourceField $field): array => jsonSamples($field->value, $contract), $object->fields));
    $whole = array_map(static fn(array $each): mixed => $each[0], $samples);
    $each = array_merge(...array_map(
        static fn(string $name, array $values): array => array_map(static fn(mixed $value): object => (object) [...$whole, $name => $value], $values),
        array_keys($samples),
        array_values($samples),
    ));
    $required = array_filter($object->fields, static fn(ResourceField $field): bool => !$field->optional);
    $least = array_intersect_key($whole, array_flip(array_map(static fn(ResourceField $field): string => $field->name, $required)));

    return [
        ...($whole === [] ? [] : [(object) $whole, ...$each, (object) $least]),
        ...($required === [] ? [[]] : []),
        ...($object->doubt === null ? [] : [(object) [...$whole, 'other' => 'text']]),
    ];
}

/**
 * The value as a client takes it: each object that has a field takes others besides.
 */
function openJson(FieldValue $value): FieldValue
{
    return match (true) {
        $value instanceof ObjectValue && $value->fields !== [] => new ObjectValue(array_map(
            static fn(ResourceField $field): ResourceField => new ResourceField($field->name, openJson($field->value), $field->optional, $field->location),
            $value->fields,
        ), $value->doubt ?? new Doubt('A client ignores the fields it does not know.')),
        $value instanceof UnionValue => UnionValue::of(...array_map(openJson(...), $value->members)),
        $value instanceof ListValue => new ListValue(openJson($value->items)),
        default => $value,
    };
}

it('tells how the JSON after a change fits the JSON before', function (FieldValue $before, FieldValue $after, JsonFit $fit): void {
    expect(new JsonFits(jsonFitsBefore(), jsonFitsAfter())->fit($before, $after))->toBe($fit);
})->with('json fits');

it('says JSON after fits only where a client before takes every JSON after', function (FieldValue $before, FieldValue $after, JsonFit $fit): void {
    if ($fit === JsonFit::Untold) {
        $this->markTestSkipped('Nexus does not say whether the JSON fits.');
    }

    $resources = [
        ...array_map(static fn(TypedValue $json): TypedValue => new TypedValue(openJson($json->value)), jsonFitsBefore()->resources),
        // A class the contract lacks gives JSON Nexus cannot tell.
        'App\GhostResource' => new TypedValue(new UnknownValue()),
    ];
    $samples = jsonSamples($after, jsonFitsAfter());
    $refused = array_values(array_filter($samples, static fn(mixed $json): bool => !jsonConforms(openJson($before), $json, $resources)));

    expect($samples)->not->toBe([])
        ->and($refused === [])->toBe($fit === JsonFit::Fits, (string) json_encode($refused));
})->with('json fits');

it('leaves the JSON of a class a field nests to the class itself', function (): void {
    expect(new JsonFits(jsonFitsBefore(), jsonFitsAfter())->fit(resourceOf('App\UserResource'), resourceOf('App\UserResource')))->toBe(JsonFit::Fits);
});

it('compares resources that nest themselves without end', function (): void {
    $node = static fn(string $class, ScalarValue $id): TypedValue => new TypedValue(jsonObject(['id' => $id, 'parent' => resourceOf($class, nullable: true)]));
    $before = new ApiContract(['App\NodeResource' => $node('App\NodeResource', ScalarValue::Integer)]);

    expect(new JsonFits($before, new ApiContract(['App\TreeResource' => $node('App\TreeResource', ScalarValue::Integer)]))->fit(resourceOf('App\NodeResource'), resourceOf('App\TreeResource')))
        ->toBe(JsonFit::Fits)
        ->and(new JsonFits($before, new ApiContract(['App\TreeResource' => $node('App\TreeResource', ScalarValue::String)]))->fit(resourceOf('App\NodeResource'), resourceOf('App\TreeResource')))
        ->toBe(JsonFit::Breaks);
});
