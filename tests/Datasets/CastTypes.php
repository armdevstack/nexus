<?php

declare(strict_types=1);

/*
 * Casts as Laravel\ModelCasts keeps them, and whether Nexus knows that Eloquent reads NULL
 * through each as null. App\Models\Status is an enum, App\Models\MoneyCast a cast class whose
 * get() gives a default for null, and App\Models\CastableStatus an enum that is Castable
 * through MoneyCast (see castTypeFiles()). The unit test of Laravel\CastTypes checks the
 * answers; tests/Conformance reads NULL through each cast with Eloquent.
 */
dataset('cast types', [
    ...array_map(static fn(string $type): array => [$type, true], [
        'array', 'bool', 'boolean', 'collection', 'date', 'datetime', 'decimal:2', 'double', 'encrypted',
        'encrypted:array', 'encrypted:collection', 'encrypted:json', 'encrypted:object', 'float', 'hashed',
        'immutable_date', 'immutable_datetime', 'int', 'integer', 'json', 'json:unicode', 'object', 'real',
        'string', 'timestamp', 'date:Y-m-d', 'datetime:Y-m-d H:i', 'immutable_date:Y-m-d',
        'immutable_datetime:Y-m-d H:i', ' Integer ', 'BOOLEAN',
    ]),
    'an enum' => ['App\Models\Status', true],
    'a Laravel cast class' => ['Illuminate\Database\Eloquent\Casts\AsCollection', true],
    'a Laravel cast class with arguments' => ['Illuminate\Database\Eloquent\Casts\AsEnumCollection:App\Models\Status', true],
    'a cast class of the project' => ['App\Models\MoneyCast', false],
    'a cast class of the project with arguments' => ['App\Models\MoneyCast:EUR', false],
    'a cast Eloquent does not know' => ['boolen', false],
    'a date format in another case' => ['DateTime:Y-m-d', false],
    'a cast type in the case of a class of PHP, which Eloquent takes for the class' => ['DateTime', false],
    'the same between spaces, which names no class' => [' DateTime ', true],
    'an enum that is Castable, which Eloquent casts through castUsing()' => ['App\Models\CastableStatus', false],
]);
