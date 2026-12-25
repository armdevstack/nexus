<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Schema;

use Nexus\Graph\SourceLocation;

/**
 * A table of the replayed schema: its columns in definition order, its foreign keys, the
 * columns it no longer has, and the migrations that created and altered it.
 */
final class Table
{
    /**
     * @var array<string, Column>
     */
    private array $columns = [];

    /**
     * @var array<string, ForeignKey> keyed by the local column
     */
    private array $foreignKeys = [];

    /**
     * @var array<string, DroppedColumn>
     */
    private array $droppedColumns = [];

    /**
     * @var list<string>
     */
    private array $alteredBy = [];

    private ?SourceLocation $unread = null;

    /**
     * @param string|null $createdBy the migration that created the table, or null for a table
     *                               that migrations alter but none creates
     * @param SourceLocation $location the Schema call that created the table, or that first
     *                                 altered it when none did
     */
    public function __construct(
        private string $name,
        public readonly ?string $createdBy,
        public readonly SourceLocation $location,
    ) {}

    /**
     * Marks the table as one a migration changes in a way Nexus could not read, so that it
     * may have columns the replay does not know, and so are the columns it has and those it
     * dropped: any of them may be changed or back. A column defined later is not marked. The
     * first such line is kept.
     */
    public function leaveUnread(SourceLocation $location): void
    {
        $this->unread ??= $location;
        $this->columns = array_map(static fn(Column $column): Column => $column->leftUnread($location), $this->columns);
        $this->droppedColumns = array_map(static fn(DroppedColumn $column): DroppedColumn => $column->leftUnread($location), $this->droppedColumns);
    }

    /**
     * The first line that changes the table in a way Nexus could not read; null when it read
     * every change.
     */
    public function unread(): ?SourceLocation
    {
        return $this->unread;
    }

    /**
     * The table's name now, after any renames so far.
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Gives the table its new name; only {@see DatabaseSchema::rename()} calls it, since the
     * schema keys its tables by name and points the foreign keys that reference the table at
     * the new one.
     */
    public function rename(string $name): void
    {
        $this->name = $name;
    }

    /**
     * @return list<Column> in definition order
     */
    public function columns(): array
    {
        return array_values($this->columns);
    }

    /**
     * Adds the column at the end, or replaces the column of the same name where it stands, as
     * a definition ending in `change()` does. A column added back is no longer dropped.
     */
    public function putColumn(Column $column): void
    {
        $this->columns[$column->name] = $column;
        unset($this->droppedColumns[$column->name]);
    }

    /**
     * Removes the column and the foreign key on it, and records it as dropped at the line, even
     * when the table does not have it: after the migration, the database does not.
     */
    public function dropColumn(string $name, SourceLocation $location): void
    {
        unset($this->columns[$name], $this->foreignKeys[$name]);
        $this->droppedColumns[$name] = new DroppedColumn($name, null, $location);
    }

    /**
     * Renames the column where it stands, keeping its definition, and moves its own foreign
     * key to the new name; the old name is recorded as renamed at the line. A column the table
     * does not have only has its old name recorded. The keys of other tables that point at it
     * follow through {@see DatabaseSchema::renameReferencedColumn()}.
     */
    public function renameColumn(string $from, string $to, SourceLocation $location): void
    {
        $column = $this->columns[$from] ?? null;
        unset($this->droppedColumns[$to]);
        $this->droppedColumns[$from] = new DroppedColumn($from, $to, $location);

        if ($column === null) {
            return;
        }

        $this->columns = $this->replaceKey($this->columns, $from, $to, $column->withName($to));

        $foreignKey = $this->foreignKeys[$from] ?? null;

        if ($foreignKey !== null) {
            unset($this->foreignKeys[$from]);
            $this->foreignKeys[$to] = $foreignKey->withColumn($to);
        }
    }

    /**
     * The column names a migration dropped or renamed away and no later one added back, in the
     * order they went.
     *
     * @return list<DroppedColumn>
     */
    public function droppedColumns(): array
    {
        return array_values($this->droppedColumns);
    }

    /**
     * The foreign keys of the table, at most one per column.
     *
     * @return list<ForeignKey>
     */
    public function foreignKeys(): array
    {
        return array_values($this->foreignKeys);
    }

    /**
     * Adds the key on its column, in place of any key the column already has.
     */
    public function addForeignKey(ForeignKey $foreignKey): void
    {
        $this->foreignKeys[$foreignKey->column] = $foreignKey;
    }

    /**
     * Removes the key with this constraint name; false when the table has none, so that the
     * caller can report it.
     */
    public function dropForeignKey(string $name): bool
    {
        $column = array_find_key(
            $this->foreignKeys,
            static fn(ForeignKey $foreignKey): bool => $foreignKey->name === $name,
        );

        if ($column === null) {
            return false;
        }

        unset($this->foreignKeys[$column]);

        return true;
    }

    /**
     * Keeps the foreign keys that point at a table pointing at it after the table is renamed.
     */
    public function retargetTable(string $from, string $to): void
    {
        foreach ($this->foreignKeys as $column => $foreignKey) {
            if ($foreignKey->referencedTable === $from) {
                $this->foreignKeys[$column] = $foreignKey->withReferencedTable($to);
            }
        }
    }

    /**
     * Keeps the foreign keys that point at a column pointing at it after the column is renamed.
     */
    public function retargetColumn(string $table, string $from, string $to): void
    {
        foreach ($this->foreignKeys as $column => $foreignKey) {
            if ($foreignKey->referencedTable === $table && $foreignKey->referencedColumn === $from) {
                $this->foreignKeys[$column] = $foreignKey->withReferencedColumn($to);
            }
        }
    }

    /**
     * The migrations that changed or renamed the table after the one that created it, each
     * once, in the order they ran.
     *
     * @return list<string>
     */
    public function alteredBy(): array
    {
        return $this->alteredBy;
    }

    /**
     * Records the migration as one that altered the table, unless it already is or it is the
     * migration that created the table.
     */
    public function markAlteredBy(string $migration): void
    {
        if (! in_array($migration, $this->alteredBy, true) && $migration !== $this->createdBy) {
            $this->alteredBy[] = $migration;
        }
    }

    /**
     * @param array<string, Column> $columns
     *
     * @return array<string, Column>
     */
    private function replaceKey(array $columns, string $from, string $to, Column $replacement): array
    {
        $result = [];

        // By the column's own name: PHP turns a key such as "2024" into an integer.
        foreach ($columns as $column) {
            if ($column->name === $from) {
                $result[$to] = $replacement;
            } elseif ($column->name !== $to) {
                $result[$column->name] = $column;
            }
        }

        return $result;
    }
}
