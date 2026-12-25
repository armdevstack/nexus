<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use Nexus\Project\Project;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;

/**
 * Reads the database driver of the default connection of a project from the files it
 * commits, as Laravel picks it: config/database.php names the default connection, or reads
 * DB_CONNECTION with `env()`, which `.env.example` sets for a copy of the project, and gives
 * the driver of each connection, also through a variable the file sets before it returns.
 * The `.env` of a deployment is not committed, so the driver it sets may differ.
 */
final readonly class DatabaseDrivers
{
    private const string CONFIG = 'config/database.php';

    private const string EXAMPLE = '.env.example';

    private const string VARIABLE = 'DB_CONNECTION';

    /**
     * @param PhpFileParser $parser parses config/database.php
     */
    public function __construct(
        private PhpFileParser $parser,
    ) {}

    /**
     * The driver of the default connection, and how the files tell it.
     */
    public function of(Project $project): ProjectDatabase
    {
        $config = $this->config($project);

        if ($config instanceof ProjectDatabase) {
            return $config;
        }

        $default = $config['default'] ?? null;
        $connection = Ast::string($default);

        return match (true) {
            $connection !== null => self::driver($config, $connection, self::CONFIG . " names the default connection {$connection}"),
            $default instanceof FuncCall && self::readsVariable($default) => $this->picked($project, $config, Ast::string(Ast::argument($default, 1, 'default'))),
            default => new ProjectDatabase(null, self::CONFIG . ' names the default connection in a way Nexus does not read.'),
        };
    }

    /**
     * The driver of the connection of the name, such as the one a model names, and how the
     * files tell it.
     */
    public function connection(Project $project, string $name): ProjectDatabase
    {
        $config = $this->config($project);

        return $config instanceof ProjectDatabase ? $config : self::driver($config, $name, "The code names the connection {$name}");
    }

    /**
     * @return array<string, Expr>|ProjectDatabase the entries of config/database.php; why
     *                                             there are none to read, with no driver
     */
    private function config(Project $project): array|ProjectDatabase
    {
        $code = $project->read(self::CONFIG);
        $config = $code === null ? null : $this->returned($code);

        return match (true) {
            $code === null => new ProjectDatabase(null, 'The project has no ' . self::CONFIG . ', which names the connections and their drivers.'),
            $config === null => new ProjectDatabase(null, 'Nexus cannot read the array ' . self::CONFIG . ' returns.'),
            default => $config,
        };
    }

    /**
     * @return array<string, Expr>|null the entries of the array the file returns, by their
     *                                   written keys, a variable the file sets before it
     *                                   returns in place of a connection; null when it
     *                                   returns none Nexus reads
     */
    private function returned(string $code): ?array
    {
        try {
            $statements = $this->parser->parseCode($code);
        } catch (UnparsableFile) {
            return null;
        }

        $variables = [];

        foreach ($statements as $statement) {
            $assign = $statement instanceof Expression ? $statement->expr : null;

            if ($assign instanceof Assign && $assign->var instanceof Variable && is_string($assign->var->name)) {
                $variables[$assign->var->name] = $assign->expr;
            }

            if ($statement instanceof Return_) {
                return $statement->expr instanceof Array_ ? self::withConnections(self::entries($statement->expr), $variables) : null;
            }
        }

        return null;
    }

    /**
     * @param array<string, Expr> $config the entries of config/database.php
     * @param string|null $fallback the connection `env()` falls back to
     */
    private function picked(Project $project, array $config, ?string $fallback): ProjectDatabase
    {
        $example = $this->exampleValue($project);

        return match (true) {
            $example !== null => self::driver($config, $example, self::VARIABLE . "={$example} in " . self::EXAMPLE . ' picks the default connection'),
            $fallback !== null => self::driver($config, $fallback, self::CONFIG . " falls back to the default connection {$fallback}, as " . self::EXAMPLE . ' sets no ' . self::VARIABLE),
            default => new ProjectDatabase(null, self::EXAMPLE . ' sets no ' . self::VARIABLE . ', and ' . self::CONFIG . ' falls back to no connection Nexus can read.'),
        };
    }

    /**
     * @return string|null the value `.env.example` gives DB_CONNECTION; null when it sets none
     */
    private function exampleValue(Project $project): ?string
    {
        $lines = explode("\n", str_replace("\r", '', $project->read(self::EXAMPLE) ?? ''));
        $value = null;

        // As in the .env Laravel reads, the last line that sets the variable wins.
        foreach ($lines as $line) {
            $matched = preg_match('/^\s*(?:export\s+)?' . self::VARIABLE . '\s*=\s*(["\']?)([^"\'#\s]*)\1/', $line, $match) === 1;
            $value = $matched && $match[2] !== '' ? $match[2] : $value;
        }

        return $value;
    }

    /**
     * @param array<string, Expr> $config the entries of config/database.php
     * @param string $how how the files pick the connection, the start of a sentence
     */
    private static function driver(array $config, string $connection, string $how): ProjectDatabase
    {
        $connections = $config['connections'] ?? null;
        $entry = $connections instanceof Array_ ? self::entries($connections)[$connection] ?? null : null;
        $name = $entry instanceof Array_ ? Ast::string(self::entries($entry)['driver'] ?? null) : null;
        $driver = $name === null ? null : DatabaseDriver::tryFrom($name);

        return match (true) {
            $driver !== null => new ProjectDatabase($driver, "{$how}, whose driver is {$driver->value}."),
            $name !== null => new ProjectDatabase(null, "{$how}, whose driver {$name} is no driver of Laravel."),
            default => new ProjectDatabase(null, "{$how}, which " . self::CONFIG . ' gives no driver Nexus can read.'),
        };
    }

    private static function readsVariable(FuncCall $call): bool
    {
        return $call->name instanceof Name
            && $call->name->toLowerString() === 'env'
            && Ast::string(Ast::argument($call, 0, 'key')) === self::VARIABLE;
    }

    /**
     * @param array<string, Expr> $config the entries of config/database.php
     * @param array<string, Expr> $variables the value each variable holds where the file
     *                                       returns, by name
     *
     * @return array<string, Expr> the entries, with each connection a variable holds written
     *                             in its place
     */
    private static function withConnections(array $config, array $variables): array
    {
        $connections = $config['connections'] ?? null;

        if (! $connections instanceof Array_) {
            return $config;
        }

        $items = array_map(static fn(ArrayItem $item): ArrayItem => self::held($item, $variables), $connections->items);

        return [...$config, 'connections' => new Array_($items)];
    }

    /**
     * @param array<string, Expr> $variables the value each variable holds, by name
     *
     * @return ArrayItem the connection, with the value the variable it is holds in its place
     */
    private static function held(ArrayItem $connection, array $variables): ArrayItem
    {
        $name = $connection->value instanceof Variable && is_string($connection->value->name) ? $connection->value->name : null;

        return $name !== null && isset($variables[$name]) ? new ArrayItem($variables[$name], $connection->key) : $connection;
    }

    /**
     * @return array<string, Expr> the elements of the array whose keys are written strings
     */
    private static function entries(Array_ $array): array
    {
        $entries = [];

        foreach ($array->items as $item) {
            $key = Ast::string($item->key);

            if ($key !== null) {
                $entries[$key] = $item->value;
            }
        }

        return $entries;
    }
}
