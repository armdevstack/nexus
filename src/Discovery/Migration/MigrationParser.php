<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Blueprint\BlueprintParser;
use Nexus\Discovery\Migration\Change\AlterTable;
use Nexus\Discovery\Migration\Change\CreateTable;
use Nexus\Discovery\Migration\Change\DropColumn;
use Nexus\Discovery\Migration\Change\DropTable;
use Nexus\Discovery\Migration\Change\LeaveUnread;
use Nexus\Discovery\Migration\Change\RenameTable;
use Nexus\Discovery\Migration\Change\RunStatement;
use Nexus\Discovery\Migration\Change\SchemaChange;
use Nexus\Discovery\Migration\Change\TableOperation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\PhpFileParser;
use Nexus\Php\StatementBudget;
use Nexus\Php\UnparsableFile;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * Reads the `up()` method of a migration into the schema changes it makes, in the order they
 * run: each Schema call, with its blueprint callback read into table operations.
 */
final readonly class MigrationParser
{
    /**
     * The most statements one `up()` may run through its loops and helper methods: far more
     * than any real migration, and a bound on one that calls helpers that call each other.
     */
    private const int MAX_STATEMENTS = 20_000;

    private const array OPERATIONS = ['create', 'table', 'drop', 'dropIfExists', 'rename', 'dropColumns'];

    /**
     * Schema methods that run a blueprint callback on an existing table when a condition holds.
     */
    private const array CONDITIONAL_ALTERS = ['whenTableHasColumn', 'whenTableDoesntHaveColumn', 'whenTableHasIndex', 'whenTableDoesntHaveIndex'];

    /**
     * @param PhpFileParser $parser parses the migration file
     * @param SchemaCallFinder $schemaCalls finds the Schema calls `up()` makes, through its
     *                                      helper methods
     * @param BlueprintParser $blueprints reads each blueprint callback
     * @param RawSql $rawSql tells which raw SQL of the migration may change columns
     */
    public function __construct(
        private PhpFileParser $parser,
        private SchemaCallFinder $schemaCalls,
        private BlueprintParser $blueprints,
        private RawSql $rawSql,
    ) {}

    /**
     * The schema changes the migration's `up()` makes, in the order they run; none for a file
     * without a class or without `up()`. A Schema call whose table name the source does not
     * spell out is reported and skipped; one whose callback it does not spell out is reported
     * and kept without the callback's changes. A migration that runs past the statement budget
     * is read up to there, with a warning. Whatever is reported also leaves its table, or the
     * whole schema when the table is unknown, marked as not fully read, and so does raw SQL
     * that may define tables.
     *
     * @return list<SchemaChange>
     *
     * @throws UnparsableFile when the file cannot be read or parsed
     */
    public function parse(MigrationFile $file, ClassIndex $classes, DiagnosticScope $diagnostics): array
    {
        $class = new NodeFinder()->findFirstInstanceOf($this->parser->parse($file->path), Class_::class);
        $up = $class?->getMethod('up');

        if ($class === null || $up === null) {
            return [];
        }

        $migration = new MigrationContext($file, $class, $classes, $diagnostics, new StatementBudget(self::MAX_STATEMENTS), new UnreadLog());
        $changes = [];

        foreach ($this->schemaCalls->find($class, $up, $migration->budget) as $schemaCall) {
            $change = $this->change($schemaCall, $migration);
            $unread = $migration->unread->take();

            if ($change !== null) {
                $changes[] = $change;
            }

            if ($unread !== null) {
                $changes[] = new LeaveUnread($change instanceof CreateTable || $change instanceof AlterTable ? $change->table : null, $unread);
            }
        }

        if ($migration->budget->isExceeded()) {
            $changes[] = new LeaveUnread(null, $migration->location($up));
            $diagnostics->warning(sprintf(
                'up() runs more than %s statements through its loops and helper methods; Nexus stopped reading there, so the schema changes after that point are missing.',
                number_format(self::MAX_STATEMENTS),
            ), $migration->location($up));
        }

        return $changes;
    }

    private function change(SchemaCall $schemaCall, MigrationContext $migration): ?SchemaChange
    {
        $call = $schemaCall->call;
        $written = Ast::methodName($call);

        if ($this->schemaCalls->isInheritedHelper($migration->class, $call)) {
            $migration->notice("up() calls {$written}(), which the migration class does not declare: a parent or a trait may change any table there, which Nexus does not read.", $call);

            return null;
        }
        // The Schema builder's methods are PHP methods, so their names are not case-sensitive.
        $operation = $written === null ? null : array_find(
            [...self::OPERATIONS, ...self::CONDITIONAL_ALTERS],
            static fn(string $name): bool => strcasecmp($name, $written) === 0,
        );

        if ($operation === null) {
            return $this->rawSql->isCall($call) ? $this->statement($schemaCall, $migration) : null;
        }

        $isConditional = in_array($operation, self::CONDITIONAL_ALTERS, true);

        $location = $migration->location($call);
        $file = $migration->file->name;
        $table = $schemaCall->values->string(Ast::argument($call, 0, $operation === 'rename' ? 'from' : 'table'));

        if ($table === null && $operation === 'create') {
            // A table created under any name is a new one: Laravel refuses a name a table has, so the others stand.
            $migration->diagnostics->notice('The table name passed to Schema::create() cannot be read from the source.', $migration->location($call));

            return null;
        }

        if ($table === null) {
            $migration->notice("The table name passed to Schema::{$operation}() cannot be read from the source.", $call);

            return null;
        }

        if ($isConditional) {
            return new AlterTable($table, $this->operations($schemaCall, 2, $table, $migration), $file, $location);
        }

        return match ($operation) {
            'create' => new CreateTable($table, $this->operations($schemaCall, 1, $table, $migration), $file, $location),
            'table' => new AlterTable($table, $this->operations($schemaCall, 1, $table, $migration), $file, $location),
            'rename' => $this->rename($schemaCall, $table, $migration),
            'dropColumns' => new AlterTable($table, $this->droppedColumns($schemaCall, $migration), $file, $location),
            default => new DropTable($table),
        };
    }

    /**
     * @return list<TableOperation>
     */
    private function operations(SchemaCall $schemaCall, int $position, string $table, MigrationContext $migration): array
    {
        $callback = $schemaCall->values->resolve(Ast::argument($schemaCall->call, $position, 'callback'));

        if ($callback instanceof Closure || $callback instanceof ArrowFunction) {
            return $this->blueprints->parse($callback, $table, $migration, $schemaCall->values->inside($callback));
        }

        $migration->notice('The blueprint callback cannot be read from the source.', $schemaCall->call);

        return [];
    }

    /**
     * A raw SQL statement that may change columns, reported, since Nexus does not replay it.
     */
    private function statement(SchemaCall $schemaCall, MigrationContext $migration): ?RunStatement
    {
        $statement = $this->rawSql->statement($schemaCall->call, $schemaCall->values, $migration->location($schemaCall->call));

        if ($statement !== null) {
            $migration->diagnostics->notice(
                $statement->sql === null
                    ? 'The SQL statement cannot be read from the source and may change any table, which Nexus does not replay; every table is taken as not fully read.'
                    : 'The SQL statement may change the columns of tables, which Nexus does not replay; the tables it names are taken as not fully read.',
                $statement->location,
            );
        }

        return $statement;
    }

    private function rename(SchemaCall $schemaCall, string $from, MigrationContext $migration): ?RenameTable
    {
        $to = $schemaCall->values->string(Ast::argument($schemaCall->call, 1, 'to'));

        if ($to === null) {
            $migration->notice('The new table name passed to Schema::rename() cannot be read from the source.', $schemaCall->call);

            return null;
        }

        return new RenameTable($from, $to, $migration->file->name, $migration->location($schemaCall->call));
    }

    /**
     * The columns `Schema::dropColumns('posts', ['a', 'b'])` drops; none, after a notice, when
     * the source does not spell their names out.
     *
     * @return list<TableOperation>
     */
    private function droppedColumns(SchemaCall $schemaCall, MigrationContext $migration): array
    {
        $columns = $schemaCall->values->strings(Ast::argument($schemaCall->call, 1, 'columns'));

        if ($columns === null) {
            $migration->notice('The column names passed to Schema::dropColumns() cannot be read from the source.', $schemaCall->call);

            return [];
        }

        $location = $migration->location($schemaCall->call);

        return array_map(static fn(string $column): DropColumn => new DropColumn($column, $location), $columns);
    }
}
