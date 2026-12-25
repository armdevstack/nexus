<?php

declare(strict_types=1);

use Nexus\Laravel\DatabaseDriver;

/**
 * The drivers whose answers the cases give, in their order.
 */
const COLUMN_DRIVERS = [DatabaseDriver::MySql, DatabaseDriver::MariaDb, DatabaseDriver::PgSql, DatabaseDriver::Sqlite];

/*
 * Column types as the column nodes keep them, each with the Blueprint method of the installed
 * Laravel that makes such a column (null where none does any more), the arguments it takes
 * after the name, a value to insert (null lets the database give an id), and the JSON Nexus
 * says the column gives an attribute without a cast, as FieldValue::key() writes it, from
 * MySQL, MariaDB, PostgreSQL and SQLite in turn. The unit test of Laravel\ColumnJson checks the
 * answers; tests/Conformance inserts each value into a real database of each driver it can
 * reach and reads it back through Eloquent.
 */
const COLUMN_JSON = [
    'bigIncrements' => ['bigIncrements', [], null, ['integer', 'integer', 'integer', 'integer']],
    'bigInteger' => ['bigInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'binary' => ['binary', [], 'bytes', ['unknown', 'unknown', 'unknown', 'unknown']],
    'boolean' => ['boolean', [], true, ['integer', 'integer', 'boolean', 'integer']],
    'char' => ['char', [], 'text', ['string', 'string', 'string', 'string']],
    'computed' => ['computed', ['1 + 1'], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'date' => ['date', [], '2024-01-02', ['string', 'string', 'string', 'string']],
    'dateTime' => ['dateTime', [], '2024-01-02 03:04:05', ['string', 'string', 'string', 'string']],
    'dateTimeTz' => ['dateTimeTz', [], '2024-01-02 03:04:05', ['string', 'string', 'string', 'string']],
    'decimal' => ['decimal', [], '3.50', ['string', 'string', 'string', 'number']],
    'double' => ['double', [], 2.5, ['number', 'number', 'number', 'number']],
    'enum' => ['enum', [['draft', 'published']], 'draft', ['string', 'string', 'string', 'string']],
    'float' => ['float', [], 2.5, ['number', 'number', 'number', 'number']],
    'foreignId' => ['foreignId', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'foreignUlid' => ['foreignUlid', [], '01ARZ3NDEKTSV4RRFFQ69G5FAV', ['string', 'string', 'string', 'string']],
    'foreignUuid' => ['foreignUuid', [], '0f8fad5b-d9cb-469f-a165-70867728950e', ['string', 'string', 'string', 'string']],
    'geography' => ['geography', [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'geometry' => ['geometry', [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'geometryCollection' => [null, [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'increments' => ['increments', [], null, ['integer', 'integer', 'integer', 'integer']],
    'integer' => ['integer', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'integerIncrements' => ['integerIncrements', [], null, ['integer', 'integer', 'integer', 'integer']],
    'ipAddress' => ['ipAddress', [], '127.0.0.1', ['string', 'string', 'string', 'string']],
    'json' => ['json', [], '{"a": 1}', ['string', 'string', 'string', 'string']],
    'jsonb' => ['jsonb', [], '{"a": 1}', ['string', 'string', 'string', 'string']],
    'lineString' => [null, [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'longText' => ['longText', [], 'text', ['string', 'string', 'string', 'string']],
    'macAddress' => ['macAddress', [], '08:00:2b:01:02:03', ['string', 'string', 'string', 'string']],
    'mediumIncrements' => ['mediumIncrements', [], null, ['integer', 'integer', 'integer', 'integer']],
    'mediumInteger' => ['mediumInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'mediumText' => ['mediumText', [], 'text', ['string', 'string', 'string', 'string']],
    'multiLineString' => [null, [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'multiPoint' => [null, [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'multiPolygon' => [null, [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'point' => [null, [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'polygon' => [null, [], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'set' => ['set', [['a', 'b']], 'a', ['string', 'string', 'unknown', 'unknown']],
    'smallIncrements' => ['smallIncrements', [], null, ['integer', 'integer', 'integer', 'integer']],
    'smallInteger' => ['smallInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'string' => ['string', [], 'text', ['string', 'string', 'string', 'string']],
    'text' => ['text', [], 'text', ['string', 'string', 'string', 'string']],
    'time' => ['time', [], '03:04:05', ['string', 'string', 'string', 'string']],
    'timeTz' => ['timeTz', [], '03:04:05', ['string', 'string', 'string', 'string']],
    'timestamp' => ['timestamp', [], '2024-01-02 03:04:05', ['string', 'string', 'string', 'string']],
    'timestampTz' => ['timestampTz', [], '2024-01-02 03:04:05', ['string', 'string', 'string', 'string']],
    'tinyIncrements' => ['tinyIncrements', [], null, ['integer', 'integer', 'integer', 'integer']],
    'tinyInteger' => ['tinyInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'tinyText' => ['tinyText', [], 'text', ['string', 'string', 'string', 'string']],
    'tsvector' => ['tsvector', [], 'a b', ['unknown', 'unknown', 'string', 'unknown']],
    'ulid' => ['ulid', [], '01ARZ3NDEKTSV4RRFFQ69G5FAV', ['string', 'string', 'string', 'string']],
    'unsignedBigInteger' => ['unsignedBigInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'unsignedDecimal' => ['decimal', [], '3.50', ['string', 'string', 'string', 'number']],
    'unsignedDouble' => ['double', [], 2.5, ['number', 'number', 'number', 'number']],
    'unsignedFloat' => ['float', [], 2.5, ['number', 'number', 'number', 'number']],
    'unsignedInteger' => ['unsignedInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'unsignedMediumInteger' => ['unsignedMediumInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'unsignedSmallInteger' => ['unsignedSmallInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'unsignedTinyInteger' => ['unsignedTinyInteger', [], 7, ['integer', 'integer', 'integer', 'integer']],
    'uuid' => ['uuid', [], '0f8fad5b-d9cb-469f-a165-70867728950e', ['string', 'string', 'string', 'string']],
    'vector' => ['vector', [3], null, ['unknown', 'unknown', 'unknown', 'unknown']],
    'year' => ['year', [], 2024, ['string', 'string', 'integer', 'integer']],
];

// Each case starts with its column type.
dataset('column json', array_combine(array_keys(COLUMN_JSON), array_map(
    static fn(string $type, array $case): array => [$type, ...$case],
    array_keys(COLUMN_JSON),
    COLUMN_JSON,
)));
