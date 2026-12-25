<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Nexus\Laravel\DatabaseDriver;
use Nexus\Laravel\UnknownValue;

/**
 * The environment variable that gives the test the URL of a database of the driver, such as
 * `mysql://root:secret@127.0.0.1:3306/nexus`; SQLite runs in memory and needs none.
 */
function databaseUrlVariable(DatabaseDriver $driver): string
{
    return 'NEXUS_TEST_' . strtoupper($driver->value) . '_URL';
}

/**
 * What Eloquent reads from a column the Blueprint method makes after the value goes in, on a
 * table that is dropped after.
 *
 * @param list<mixed> $arguments what the method takes after the name of the column
 */
function readColumnBack(Connection $connection, string $method, array $arguments, mixed $value): mixed
{
    $schema = $connection->getSchemaBuilder();
    $schema->dropIfExists('nexus_columns');
    $schema->create('nexus_columns', static function (Blueprint $table) use ($method, $arguments): void {
        $table->{$method}('value', ...$arguments);
    });

    try {
        $rows = $connection->table('nexus_columns');
        // Without a value, the database gives the column an id; insert() leaves out an empty row.
        $value === null ? $rows->insertGetId([], 'value') : $rows->insert(['value' => $value]);
        $model = new class extends Model {
            protected $table = 'nexus_columns';
        };

        return $model->newQuery()->firstOrFail()->getAttribute('value');
    } finally {
        $schema->drop('nexus_columns');
    }
}

it('tells the JSON a column without a cast gives from a real database', function (DatabaseDriver $driver): void {
    $url = getenv(databaseUrlVariable($driver));

    if ($driver !== DatabaseDriver::Sqlite && ! is_string($url)) {
        $this->markTestSkipped('Set ' . databaseUrlVariable($driver) . ' to read the columns of a database of the driver.');
    }

    $capsule = new Capsule();
    $capsule->addConnection($driver === DatabaseDriver::Sqlite ? ['driver' => 'sqlite', 'database' => ':memory:'] : ['driver' => $driver->value, 'url' => $url]);
    $capsule->bootEloquent();
    $mismatches = [];

    foreach (COLUMN_JSON as $type => [$method, $arguments, $value]) {
        $json = services()->columnJson()->of($type, $driver);

        // Where Nexus cannot tell, there is nothing to compare; a type of an older Laravel has no method.
        if ($json instanceof UnknownValue || $method === null) {
            continue;
        }

        $read = readColumnBack($capsule->getConnection(), $method, $arguments, $value);
        $written = json_decode(json_encode($read, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

        if (! jsonConforms($json, $written)) {
            $mismatches[] = "{$type} gives " . json_encode($read) . ", Nexus says {$json->key()}";
        }
    }

    expect($mismatches)->toBe([]);
})->with(array_combine(
    array_map(static fn(DatabaseDriver $driver): string => $driver->value, COLUMN_DRIVERS),
    array_map(static fn(DatabaseDriver $driver): array => [$driver], COLUMN_DRIVERS),
));
