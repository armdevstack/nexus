<?php

declare(strict_types=1);

use Nexus\Discovery\Migration\Blueprint\ColumnDefinition;
use Nexus\Discovery\Migration\Blueprint\ForeignKeyDefinition;
use Nexus\Discovery\Migration\Blueprint\Method\ColumnTypeMethod;
use Nexus\Laravel\DatabaseDriver;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\Naming;

it('tells the JSON each driver gives for a column without a cast', function (string $type, ?string $method, array $arguments, mixed $value, array $json): void {
    expect(array_map(static fn(DatabaseDriver $driver): string => services()->columnJson()->of($type, $driver)->key(), COLUMN_DRIVERS))->toBe($json);
})->with('column json');

it('cannot tell the JSON a column of SQL Server gives', function (): void {
    $answers = array_map(static fn(string $type): FieldValue => services()->columnJson()->of($type, DatabaseDriver::SqlServer), array_keys(COLUMN_JSON));

    expect(array_unique(array_map(static fn(FieldValue $json): string => $json->key(), $answers)))->toBe(['unknown']);
});

it('has a case for every column type the migrations read', function (): void {
    $types = new ColumnTypeMethod(new ColumnDefinition(new ForeignKeyDefinition(new Naming())))->names();

    expect(array_values(array_diff($types, array_keys(COLUMN_JSON))))->toBe([]);
});
