<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Schema;

use Nexus\Graph\SourceLocation;

/**
 * The database as the migrations replayed so far leave it: its tables, by name.
 */
final class DatabaseSchema
{
    /**
     * @var array<string, Table>
     */
    private array $tables = [];

    /**
     * @var array<string, array<string, Table>> lowercase name => the tables of that name in any
     *                                          case, by name, for the SQL that names them
     */
    private array $byLowercase = [];

    /**
     * @var array<string, string> the lowercase names of other characters than letters, digits
     *                            and `_`, such as `audit-log`, each by itself
     */
    private array $unusual = [];

    /**
     * Marks every table the schema has now as one a migration changes in a way Nexus could not
     * read, where the source does not say which table. A table created later is not marked: a
     * migration cannot change a table before it exists.
     */
    public function leaveUnread(SourceLocation $location): void
    {
        foreach ($this->tables as $table) {
            $table->leaveUnread($location);
        }
    }

    /**
     * Adds the table under its name, in place of any table of the same name.
     */
    public function create(Table $table): void
    {
        $this->tables[$table->name()] = $table;
        $this->index($table);
    }

    /**
     * Removes the table of that name, if there is one; the foreign keys of other tables that
     * point at it stay.
     */
    public function drop(string $name): void
    {
        unset($this->tables[$name], $this->byLowercase[strtolower($name)][$name]);
    }

    /**
     * @return Table|null the renamed table, or null when there is no table to rename
     */
    public function rename(string $from, string $to): ?Table
    {
        $table = $this->tables[$from] ?? null;

        if ($table === null) {
            return null;
        }

        unset($this->tables[$from], $this->byLowercase[strtolower($from)][$from]);
        $table->rename($to);
        $this->tables[$to] = $table;
        $this->index($table);

        foreach ($this->tables as $other) {
            $other->retargetTable($from, $to);
        }

        return $table;
    }

    /**
     * Points every foreign key that references the column of the table at its new name, as the
     * database keeps such keys when the column is renamed.
     */
    public function renameReferencedColumn(string $table, string $from, string $to): void
    {
        foreach ($this->tables as $other) {
            $other->retargetColumn($table, $from, $to);
        }
    }

    /**
     * The tables the SQL names, as the words of it, in any case, or, for a name of other
     * characters than letters, digits and `_`, anywhere in it. The words are read once and
     * looked up, so the cost follows the length of the SQL, not the number of tables.
     *
     * @return list<Table>
     */
    public function namedIn(string $sql): array
    {
        $sql = strtolower($sql);
        preg_match_all('/[a-z0-9_]+/', $sql, $words);
        $named = [];

        foreach (array_unique($words[0]) as $word) {
            array_push($named, ...array_values($this->byLowercase[$word] ?? []));
        }

        foreach ($this->unusual as $lowercase) {
            // A name of other characters, such as a quoted `audit-log`, is looked for as it is.
            if (str_contains($sql, $lowercase)) {
                array_push($named, ...array_values($this->byLowercase[$lowercase] ?? []));
            }
        }

        return $named;
    }

    private function index(Table $table): void
    {
        $lowercase = strtolower($table->name());
        $this->byLowercase[$lowercase][$table->name()] = $table;

        if (preg_match('/[^a-z0-9_]/', $lowercase) === 1) {
            $this->unusual[$lowercase] = $lowercase;
        }
    }

    /**
     * The table now under that name, or null when there is none.
     */
    public function table(string $name): ?Table
    {
        return $this->tables[$name] ?? null;
    }

    /**
     * The tables the migrations leave, sorted by name.
     *
     * @return list<Table>
     */
    public function tables(): array
    {
        $tables = $this->tables;
        ksort($tables, SORT_STRING);

        return array_values($tables);
    }
}
