<?php

declare(strict_types=1);

/*
 * Types a method of App\Models\Post declares it returns, a value it returns, and the JSON
 * Nexus says a value of the type gives, as FieldValue::key() writes it. Status is a string
 * enum, Rank an int enum and Side a pure enum (see castTypeFiles()). The unit test of
 * Laravel\TypeJson checks the answers; tests/Conformance calls each method and writes what it
 * returns with json_encode().
 */
dataset('type json', [
    'int' => ['int', '7', 'integer'],
    'float' => ['float', '2.5', 'number'],
    'string' => ['string', "'text'", 'string'],
    'bool' => ['bool', 'false', 'boolean'],
    'true' => ['true', 'true', 'boolean'],
    'false' => ['false', 'false', 'boolean'],
    'null' => ['null', 'null', 'null'],
    'a nullable type' => ['?string', 'null', 'string | null'],
    'a union' => ['int|float', '7', 'integer | number'],
    'a union with null' => ['string|int|null', "'text'", 'string | integer | null'],
    'a type in another case' => ['INT', '7', 'integer'],
    'Carbon' => ['\Carbon\Carbon', '\Carbon\Carbon::now()', 'string'],
    'CarbonImmutable' => ['\Carbon\CarbonImmutable', '\Carbon\CarbonImmutable::now()', 'string'],
    'CarbonInterface' => ['\Carbon\CarbonInterface', '\Carbon\Carbon::now()', 'string'],
    'the Carbon of Laravel' => ['\Illuminate\Support\Carbon', '\Illuminate\Support\Carbon::now()', 'string'],
    'Stringable' => ['\Illuminate\Support\Stringable', "new \\Illuminate\\Support\\Stringable('text')", 'string'],
    'Uri' => ['\Illuminate\Support\Uri', "new \\Illuminate\\Support\\Uri('https://example.com/a')", 'string'],
    'HtmlString, which json_encode() writes as an empty object' => ['\Illuminate\Support\HtmlString', "new \\Illuminate\\Support\\HtmlString('<b>bold</b>')", '{}'],
    'a string enum' => ['Status', 'Status::Draft', 'string'],
    'an int enum' => ['Rank', 'Rank::First', 'integer'],
    'a nullable enum' => ['?Rank', 'null', 'integer | null'],
    'a pure enum, which json_encode() cannot write' => ['Side', 'Side::Left', 'unknown'],
    'an array' => ['array', '[1]', 'unknown'],
    'mixed' => ['mixed', '7', 'unknown'],
    'a date of PHP, which json_encode() writes as its properties' => ['\DateTimeInterface', 'new \DateTimeImmutable()', 'unknown'],
    'an intersection' => ['\Countable&\ArrayAccess', 'new \ArrayObject()', 'unknown'],
    'static' => ['static', '$this', 'unknown'],
]);
