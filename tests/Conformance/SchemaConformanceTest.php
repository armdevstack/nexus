<?php

declare(strict_types=1);

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Builder as SchemaBuilder;
use Illuminate\Support\Facades\Facade;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;

/**
 * The SQLite type Laravel's SQLiteGrammar declares for each Blueprint type the fixture uses,
 * so that a column Nexus replays with the wrong type shows up as a difference.
 */
const SQLITE_TYPES = [
    'bigIncrements' => 'integer',
    'boolean' => 'tinyint',
    'char' => 'varchar',
    'dateTime' => 'datetime',
    'decimal' => 'numeric',
    'enum' => 'varchar',
    'foreignId' => 'integer',
    'foreignUuid' => 'varchar',
    'integer' => 'integer',
    'json' => 'text',
    'longText' => 'text',
    'string' => 'varchar',
    'text' => 'text',
    'timestamp' => 'datetime',
    'timestampTz' => 'datetime',
    'ulid' => 'varchar',
    'unsignedBigInteger' => 'integer',
    'unsignedInteger' => 'integer',
    'unsignedSmallInteger' => 'integer',
    'unsignedTinyInteger' => 'integer',
    'uuid' => 'varchar',
];

/**
 * Runs the migrations of a fixture against an in-memory SQLite database, the way
 * `php artisan migrate` would, and describes the schema the database ends up with.
 *
 * @return array<string, array{columns: array<string, string>, foreign_keys: list<string>}>
 */
function migrateForReal(string $project): array
{
    $capsule = new Capsule();
    $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);
    $container = $capsule->getContainer();
    $container->instance('db', $capsule->getDatabaseManager());
    $container->bind('db.schema', static fn(): SchemaBuilder => $capsule->getConnection()->getSchemaBuilder());
    $autoload = static function (string $class) use ($project): void {
        $file = "{$project}/app/" . str_replace('\\', '/', substr($class, strlen('App\\'))) . '.php';

        if (str_starts_with($class, 'App\\') && is_file($file)) {
            require_once $file;
        }
    };

    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($container);
    spl_autoload_register($autoload);

    try {
        $migrations = glob("{$project}/database/migrations/*.php") ?: [];
        sort($migrations, SORT_STRING);

        foreach ($migrations as $migration) {
            (require $migration)->up();
        }

        return describeDatabase($capsule->getConnection()->getSchemaBuilder());
    } finally {
        spl_autoload_unregister($autoload);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
    }
}

/**
 * @return array<string, array{columns: array<string, string>, foreign_keys: list<string>}>
 */
function describeDatabase(SchemaBuilder $schema): array
{
    $tables = [];

    foreach ($schema->getTableListing(schemaQualified: false) as $table) {
        $columns = [];

        foreach ($schema->getColumns($table) as $column) {
            $columns[$column['name']] = $column['type_name'] . ($column['nullable'] ? ' nullable' : '');
        }

        $foreignKeys = array_map(
            static fn(array $key): string => implode(',', $key['columns']) . " -> {$key['foreign_table']}." . implode(',', $key['foreign_columns']),
            $schema->getForeignKeys($table),
        );

        $tables[$table] = ['columns' => $columns, 'foreign_keys' => $foreignKeys];
    }

    return normalizedSchema($tables);
}

/**
 * The same description, built from the graph Nexus replays without running anything.
 *
 * @return array<string, array{columns: array<string, string>, foreign_keys: list<string>}>
 */
function describeReplay(Graph $graph): array
{
    $tables = [];

    foreach ($graph->nodes(NodeKind::Table) as $table) {
        $columns = [];
        $foreignKeys = [];

        foreach ($graph->edgesFrom(NodeId::table($table->label), EdgeKind::HasColumn) as $edge) {
            $column = $graph->node($edge->target);
            $name = substr((string) $column?->label, strlen($table->label) + 1);
            $type = (string) $column?->attributes['type'];
            $columns[$name] = (SQLITE_TYPES[$type] ?? "unmapped {$type}") . ($column?->attributes['nullable'] === true ? ' nullable' : '');

            foreach ($graph->edgesFrom($edge->target, EdgeKind::References) as $reference) {
                $foreignKeys[] = "{$name} -> " . $graph->node($reference->target)?->label;
            }
        }

        $tables[$table->label] = ['columns' => $columns, 'foreign_keys' => $foreignKeys];
    }

    return normalizedSchema($tables);
}

/**
 * @param array<string, array{columns: array<string, string>, foreign_keys: list<string>}> $tables
 *
 * @return array<string, array{columns: array<string, string>, foreign_keys: list<string>}>
 */
function normalizedSchema(array $tables): array
{
    foreach ($tables as &$table) {
        ksort($table['columns'], SORT_STRING);
        sort($table['foreign_keys'], SORT_STRING);
    }

    ksort($tables, SORT_STRING);

    return $tables;
}

it('replays the same tables, column types, nullability and foreign keys as the real database', function (): void {
    $context = collectInto('shop', migrationCollector());

    expect($context->diagnostics->all())->toBe([])
        ->and(describeReplay($context->graph))->toBe(migrateForReal(fixturePath('shop')));
});

it('records as dropped only columns the real database no longer has', function (): void {
    $dropped = array_map(
        static fn(Node $column): string => $column->label,
        collectInto('shop', migrationCollector())->graph->nodes(NodeKind::DroppedColumn),
    );
    $database = migrateForReal(fixturePath('shop'));

    expect($dropped)->toBe([
        'categories.deleted_at', 'products.brand_id', 'products.name', 'products.stock', 'sessions.ip_address',
        'sessions.user_agent', 'users.remember_token', 'wishlists.created_at', 'wishlists.item_id', 'wishlists.item_type',
        'wishlists.updated_at',
    ])->and(array_filter($dropped, static function (string $label) use ($database): bool {
        [$table, $column] = explode('.', $label, 2);

        return ! isset($database[$table]) || isset($database[$table]['columns'][$column]);
    }))->toBe([]);
});
