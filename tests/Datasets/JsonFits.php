<?php

declare(strict_types=1);

use Nexus\Api\ApiContract;
use Nexus\Api\JsonFit;
use Nexus\Api\TypedValue;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;

/**
 * The contract the values of the json fits cases nest resources of before a change: a
 * TeamResource, and a UserResource with a name never null.
 */
function jsonFitsBefore(): ApiContract
{
    return new ApiContract([
        'App\TeamResource' => new TypedValue(jsonObject(['id' => ScalarValue::Integer])),
        'App\UserResource' => new TypedValue(jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String])),
    ]);
}

/**
 * The contract after the change: TeamResource as it was, the name of UserResource may be
 * null, and a MemberResource gives what UserResource gave before.
 */
function jsonFitsAfter(): ApiContract
{
    return new ApiContract([
        'App\MemberResource' => new TypedValue(jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String])),
        'App\TeamResource' => new TypedValue(jsonObject(['id' => ScalarValue::Integer])),
        'App\UserResource' => new TypedValue(jsonObject(['id' => ScalarValue::Integer, 'name' => UnionValue::of(ScalarValue::String, ScalarValue::Null)])),
    ]);
}

/**
 * A value before a change, the value after it, and how the JSON after fits the JSON before,
 * the resources they nest read by {@see jsonFitsBefore()} and {@see jsonFitsAfter()}.
 */
dataset('json fits', static fn(): array => [
    'the same scalar' => [ScalarValue::String, ScalarValue::String, JsonFit::Fits],
    'an integer for a number' => [ScalarValue::Number, ScalarValue::Integer, JsonFit::Fits],
    'a number for an integer' => [ScalarValue::Integer, ScalarValue::Number, JsonFit::Breaks],
    'an integer for a string' => [ScalarValue::String, ScalarValue::Integer, JsonFit::Breaks],
    'null added' => [ScalarValue::String, UnionValue::of(ScalarValue::String, ScalarValue::Null), JsonFit::Breaks],
    'null taken away' => [UnionValue::of(ScalarValue::String, ScalarValue::Null), ScalarValue::String, JsonFit::Fits],
    'one member of the union left' => [UnionValue::of(ScalarValue::String, ScalarValue::Integer), ScalarValue::Integer, JsonFit::Fits],
    'a value that could be anything before' => [new UnknownValue(), ScalarValue::String, JsonFit::Fits],
    'a value Nexus cannot tell after' => [ScalarValue::String, new UnknownValue(), JsonFit::Untold],
    'items that may be null' => [new ListValue(ScalarValue::String), new ListValue(UnionValue::of(ScalarValue::String, ScalarValue::Null)), JsonFit::Breaks],
    'integer items for number items' => [new ListValue(ScalarValue::Number), new ListValue(ScalarValue::Integer), JsonFit::Fits],
    'an object for a list' => [new ListValue(ScalarValue::String), jsonObject(['id' => ScalarValue::Integer]), JsonFit::Breaks],
    'an object with no field for a list' => [new ListValue(ScalarValue::String), jsonObject(), JsonFit::Fits],
    'a field added' => [jsonObject(['id' => ScalarValue::Integer]), jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String]), JsonFit::Fits],
    'a field taken away' => [jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String]), jsonObject(['id' => ScalarValue::Integer]), JsonFit::Breaks],
    'a field the JSON may lack taken away' => [jsonObject(['id' => ScalarValue::Integer, 'name?' => ScalarValue::String]), jsonObject(['id' => ScalarValue::Integer]), JsonFit::Fits],
    'a field that may now be missing' => [jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String]), jsonObject(['id' => ScalarValue::Integer, 'name?' => ScalarValue::String]), JsonFit::Breaks],
    'a field that is now always there' => [jsonObject(['id' => ScalarValue::Integer, 'name?' => ScalarValue::String]), jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String]), JsonFit::Fits],
    'a field that may now be null' => [jsonObject(['name' => ScalarValue::String]), jsonObject(['name' => UnionValue::of(ScalarValue::String, ScalarValue::Null)]), JsonFit::Breaks],
    'a field in a nested object added' => [jsonObject(['meta' => jsonObject(['a' => ScalarValue::String])]), jsonObject(['meta' => jsonObject(['a' => ScalarValue::String, 'b' => ScalarValue::Integer])]), JsonFit::Fits],
    'a nested object left with no field' => [jsonObject(['meta' => jsonObject(['a' => ScalarValue::String])]), jsonObject(['meta' => jsonObject()]), JsonFit::Breaks],
    'a field for an object that had none' => [jsonObject(), jsonObject(['a' => ScalarValue::String]), JsonFit::Breaks],
    'an object that still has no field' => [jsonObject(), jsonObject(), JsonFit::Fits],
    'every field the JSON may lack taken away' => [jsonObject(['a?' => ScalarValue::String]), jsonObject(), JsonFit::Fits],
    'a field of an object that may have others' => [jsonObject(['id' => ScalarValue::Integer], new Doubt('It merges an array Nexus cannot read.')), jsonObject(['id' => ScalarValue::Integer, 'x' => ScalarValue::String]), JsonFit::Fits],
    'a list for an object that may be empty' => [jsonObject(['a?' => ScalarValue::String]), new ListValue(ScalarValue::String), JsonFit::Breaks],
    'a resource that may now give null' => [resourceOf('App\TeamResource'), resourceOf('App\TeamResource', nullable: true), JsonFit::Breaks],
    'a resource that no longer gives null' => [resourceOf('App\TeamResource', nullable: true), resourceOf('App\TeamResource'), JsonFit::Fits],
    'a collection of the same class' => [resourceOf('App\TeamResource', collection: true), resourceOf('App\TeamResource', collection: true), JsonFit::Fits],
    'one resource for a collection' => [resourceOf('App\TeamResource', collection: true), resourceOf('App\TeamResource'), JsonFit::Breaks],
    'a resource of a class that gives the same JSON' => [resourceOf('App\UserResource'), resourceOf('App\MemberResource'), JsonFit::Fits],
    'an object that may hold null for a resource' => [resourceOf('App\UserResource'), jsonObject(['id' => ScalarValue::Integer, 'name' => UnionValue::of(ScalarValue::String, ScalarValue::Null)]), JsonFit::Breaks],
    'a resource whose name may be null for an object' => [jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String]), resourceOf('App\UserResource'), JsonFit::Breaks],
    'a resource for an object that gives its JSON' => [jsonObject(['id' => ScalarValue::Integer, 'name' => UnionValue::of(ScalarValue::String, ScalarValue::Null)]), resourceOf('App\MemberResource'), JsonFit::Fits],
    'an object or null for a resource that may give null' => [resourceOf('App\UserResource', nullable: true), UnionValue::of(jsonObject(['id' => ScalarValue::Integer, 'name' => ScalarValue::String]), ScalarValue::Null), JsonFit::Fits],
    'a resource of a class the contract lacks before' => [resourceOf('App\GhostResource'), ScalarValue::String, JsonFit::Fits],
    'a resource of a class the contract lacks after' => [ScalarValue::String, resourceOf('App\GhostResource'), JsonFit::Untold],
]);
