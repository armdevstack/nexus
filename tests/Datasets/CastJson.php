<?php

declare(strict_types=1);

/*
 * Casts as Laravel\ModelCasts keeps them, a value of the column that is not NULL, and the JSON
 * Nexus says the attribute gives through the cast, as FieldValue::key() writes it.
 * App\Models\Status is a string enum, Rank an int enum, Side a pure enum, MoneyCast a cast
 * class of the project and CastableStatus an enum that is Castable through it (see
 * castTypeFiles()). An encrypted column holds the value as it is: the conformance test
 * decrypts with an encrypter that keeps it. AsBinary decodes with the codec `nexus`, which the
 * conformance test registers, as the uuid codec needs a package Nexus does not install. The
 * unit test of Laravel\CastJson checks the answers; tests/Conformance reads each column through
 * the cast with Eloquent and writes the value with json_encode().
 */
const CAST_JSON = [
    'int' => ['int', '12', 'integer'],
    'integer' => ['integer', '12.7', 'integer'],
    'a cast type in another case' => [' Integer ', '12', 'integer'],
    'real' => ['real', '1.5', 'number'],
    'float' => ['float', '3', 'number'],
    'double' => ['double', 2.25, 'number'],
    'decimal' => ['decimal:2', 3, 'string'],
    'string' => ['string', 5, 'string'],
    'bool' => ['bool', 0, 'boolean'],
    'boolean' => ['boolean', '1', 'boolean'],
    'object' => ['object', '{"a": 1}', 'unknown'],
    'array' => ['array', '[1, 2]', 'unknown'],
    'json' => ['json', '{"a": 1}', 'unknown'],
    'json:unicode' => ['json:unicode', '["ü"]', 'unknown'],
    'collection' => ['collection', '[1]', 'unknown'],
    'date' => ['date', '2024-01-02', 'string'],
    'datetime' => ['datetime', '2024-01-02 03:04:05', 'string'],
    'a date with a format' => ['date:Y-m-d', '2024-01-02', 'string'],
    'a datetime with a format' => ['datetime:Y-m-d H:i', '2024-01-02 03:04:05', 'string'],
    'immutable_date' => ['immutable_date', '2024-01-02', 'string'],
    'immutable_datetime' => ['immutable_datetime', '2024-01-02 03:04:05', 'string'],
    'an immutable date with a format' => ['immutable_date:Y-m-d', '2024-01-02', 'string'],
    'an immutable datetime with a format' => ['immutable_datetime:Y-m-d H:i', '2024-01-02 03:04:05', 'string'],
    'timestamp' => ['timestamp', '2024-01-02 03:04:05', 'integer'],
    'encrypted' => ['encrypted', 'secret', 'string'],
    'encrypted:array' => ['encrypted:array', '[1]', 'unknown'],
    'encrypted:collection' => ['encrypted:collection', '[1]', 'unknown'],
    'encrypted:json' => ['encrypted:json', '{"a": 1}', 'unknown'],
    'encrypted:object' => ['encrypted:object', '{"a": 1}', 'unknown'],
    'hashed' => ['hashed', '$2y$12$abcdefghijklmnopqrstuuS8aGdF0gXCGDRx1ovvAfwB8lkbUDxbu', 'string'],
    'a string enum' => ['App\Models\Status', 'draft', 'string'],
    'an int enum' => ['App\Models\Rank', 1, 'integer'],
    'a pure enum, which json_encode() cannot write' => ['App\Models\Side', 'Left', 'unknown'],
    'an enum that is Castable' => ['App\Models\CastableStatus', 'draft', 'unknown'],
    'a cast class of the project' => ['App\Models\MoneyCast', '1.00', 'unknown'],
    'AsArrayObject' => ['Illuminate\Database\Eloquent\Casts\AsArrayObject', '{"a": 1}', 'unknown'],
    'AsBinary' => ['Illuminate\Database\Eloquent\Casts\AsBinary:nexus', 'bytes', 'string | null'],
    'AsCollection' => ['Illuminate\Database\Eloquent\Casts\AsCollection', '[1]', 'unknown'],
    'AsEncryptedArrayObject' => ['Illuminate\Database\Eloquent\Casts\AsEncryptedArrayObject', '{"a": 1}', 'unknown'],
    'AsEncryptedCollection' => ['Illuminate\Database\Eloquent\Casts\AsEncryptedCollection', '[1]', 'unknown'],
    'AsEnumArrayObject' => ['Illuminate\Database\Eloquent\Casts\AsEnumArrayObject:App\Models\Status', '["draft"]', 'unknown'],
    'AsEnumCollection' => ['Illuminate\Database\Eloquent\Casts\AsEnumCollection:App\Models\Status', '["draft"]', 'unknown'],
    'AsFluent' => ['Illuminate\Database\Eloquent\Casts\AsFluent', '{"a": 1}', 'unknown'],
    'AsHtmlString, which json_encode() writes as an empty object' => ['Illuminate\Database\Eloquent\Casts\AsHtmlString', '<b>bold</b>', '{}'],
    'AsStringable' => ['Illuminate\Database\Eloquent\Casts\AsStringable', 'text', 'string'],
    'AsUri' => ['Illuminate\Database\Eloquent\Casts\AsUri', 'https://example.com/a', 'string'],
    'AsVector' => ['Illuminate\Database\Eloquent\Casts\AsVector', '[1, 2.5]', 'list of number'],
];

dataset('cast json', CAST_JSON);
