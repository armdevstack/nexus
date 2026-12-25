<?php

declare(strict_types=1);

use Nexus\Laravel\AttributeValue;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\NotNullValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;

it('tells whether a resource gives null by what it wraps', function (FieldValue $wraps, bool $collection, bool $givesNull): void {
    expect(new ResourceValue('App\Http\Resources\UserResource', $collection, $wraps)->givesNull())->toBe($givesNull);
})->with([
    'an object' => [new ObjectValue([]), false, false],
    'an object or null' => [UnionValue::of(new ObjectValue([]), ScalarValue::Null), false, true],
    'null' => [ScalarValue::Null, false, true],
    'a string' => [ScalarValue::String, false, false],
    'a value Nexus cannot tell' => [new UnknownValue(), false, true],
    'an attribute' => [new AttributeValue('author'), false, true],
    'an attribute never null' => [NotNullValue::of(new AttributeValue('author')), false, false],
    'a list' => [new ListValue(new ObjectValue([])), false, false],
    'a collection of what may be null' => [UnionValue::of(new ListValue(new ObjectValue([])), ScalarValue::Null), true, false],
]);
