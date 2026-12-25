<?php

declare(strict_types=1);

/**
 * The config/database.php of Laravel 13, cut to the default and two connections.
 */
const DATABASE_CONFIG = "<?php\n\nreturn [\n    'default' => env('DB_CONNECTION', 'sqlite'),\n\n    'connections' => [\n"
    . "        'sqlite' => ['driver' => 'sqlite', 'database' => env('DB_DATABASE')],\n"
    . "        'main' => ['driver' => 'pgsql', 'host' => env('DB_HOST', '127.0.0.1')],\n    ],\n];\n";

/**
 * @param array<string, string> $files the files of the project, by path
 * @param string|null $connection the connection the code names; null for the default one
 *
 * @return list<string|null> the driver Nexus reads, and how the files tell it
 */
function readDatabaseDriver(array $files, ?string $connection = null): array
{
    $root = temporaryProject($files);

    try {
        $project = services()->projectLoader()->load($root);
        $database = $connection === null ? services()->databaseDrivers()->of($project) : services()->databaseDrivers()->connection($project, $connection);

        return [$database->driver?->value, $database->source];
    } finally {
        removeDirectory($root);
    }
}

it('reads the driver of the default connection from the files the project commits', function (array $files, ?string $driver, string $source): void {
    expect(readDatabaseDriver($files))->toBe([$driver, $source]);
})->with([
    'the connection .env.example picks' => [
        ['config/database.php' => DATABASE_CONFIG, '.env.example' => "APP_NAME=Blog\nDB_CONNECTION=main\nDB_HOST=127.0.0.1\n"],
        'pgsql',
        'DB_CONNECTION=main in .env.example picks the default connection, whose driver is pgsql.',
    ],
    'a quoted value, of the last line that sets it' => [
        ['config/database.php' => DATABASE_CONFIG, '.env.example' => "DB_CONNECTION=sqlite\n# DB_CONNECTION=mysql\nexport DB_CONNECTION=\"main\" # the server\n"],
        'pgsql',
        'DB_CONNECTION=main in .env.example picks the default connection, whose driver is pgsql.',
    ],
    'the fallback of env() when .env.example sets none' => [
        ['config/database.php' => DATABASE_CONFIG, '.env.example' => "APP_NAME=Blog\nDB_CONNECTION=\n"],
        'sqlite',
        'config/database.php falls back to the default connection sqlite, as .env.example sets no DB_CONNECTION, whose driver is sqlite.',
    ],
    'a default config/database.php writes' => [
        ['config/database.php' => str_replace("env('DB_CONNECTION', 'sqlite')", "'main'", DATABASE_CONFIG), '.env.example' => "DB_CONNECTION=sqlite\n"],
        'pgsql',
        'config/database.php names the default connection main, whose driver is pgsql.',
    ],
    'a connection a variable holds' => [
        ['config/database.php' => str_replace("'main' => ['driver' => 'pgsql', 'host' => env('DB_HOST', '127.0.0.1')]", "'main' => \$main", "<?php\n\n\$main = ['driver' => 'sqlite'];\n\$main = ['driver' => 'mariadb'];\n\n" . substr(DATABASE_CONFIG, 7)), '.env.example' => "DB_CONNECTION=main\n"],
        'mariadb',
        'DB_CONNECTION=main in .env.example picks the default connection, whose driver is mariadb.',
    ],
    'a project that keeps its config elsewhere' => [
        ['app/Config/database.php' => DATABASE_CONFIG, '.env.example' => "DB_CONNECTION=main\n"],
        null,
        'The project has no config/database.php, which names the connections and their drivers.',
    ],
    'a connection config/database.php does not have' => [
        ['config/database.php' => DATABASE_CONFIG, '.env.example' => "DB_CONNECTION=mysql\n"],
        null,
        'DB_CONNECTION=mysql in .env.example picks the default connection, which config/database.php gives no driver Nexus can read.',
    ],
    'a driver Laravel does not have' => [
        ['config/database.php' => str_replace("'pgsql'", "'mongodb'", DATABASE_CONFIG), '.env.example' => "DB_CONNECTION=main\n"],
        null,
        'DB_CONNECTION=main in .env.example picks the default connection, whose driver mongodb is no driver of Laravel.',
    ],
    'a default Nexus does not read' => [
        ['config/database.php' => str_replace("env('DB_CONNECTION', 'sqlite')", "config('app.database')", DATABASE_CONFIG)],
        null,
        'config/database.php names the default connection in a way Nexus does not read.',
    ],
    'an env() without a fallback' => [
        ['config/database.php' => str_replace("env('DB_CONNECTION', 'sqlite')", "env('DB_CONNECTION')", DATABASE_CONFIG)],
        null,
        '.env.example sets no DB_CONNECTION, and config/database.php falls back to no connection Nexus can read.',
    ],
    'a config/database.php that does not parse' => [
        ['config/database.php' => "<?php\n\nreturn [\n"],
        null,
        'Nexus cannot read the array config/database.php returns.',
    ],
]);

it('reads the driver of a connection the code names', function (array $files, string $connection, ?string $driver, string $source): void {
    expect(readDatabaseDriver($files, $connection))->toBe([$driver, $source]);
})->with([
    'a connection config/database.php has' => [
        ['config/database.php' => DATABASE_CONFIG],
        'main',
        'pgsql',
        'The code names the connection main, whose driver is pgsql.',
    ],
    'a connection it does not have' => [
        ['config/database.php' => DATABASE_CONFIG],
        'reporting',
        null,
        'The code names the connection reporting, which config/database.php gives no driver Nexus can read.',
    ],
    'a project without config/database.php' => [
        [],
        'main',
        null,
        'The project has no config/database.php, which names the connections and their drivers.',
    ],
]);
