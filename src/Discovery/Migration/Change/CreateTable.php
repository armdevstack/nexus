<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Nexus\Graph\SourceLocation;
use Override;

/**
 * `Schema::create('posts', ...)`: a new table with the columns and foreign keys its blueprint
 * defines.
 */
final readonly class CreateTable implements SchemaChange
{
    /**
     * @param list<TableOperation> $operations the changes the blueprint makes, in the order
     *                                         they run
     * @param string $migration the name of the migration that creates the table
     * @param SourceLocation $location the line of the Schema call
     */
    public function __construct(
        public string $table,
        public array $operations,
        public string $migration,
        public SourceLocation $location,
    ) {}

    /**
     * Puts a new table, created by the migration, into the schema in place of any table of the
     * same name, and applies the blueprint's operations to it. A table of that name that still
     * exists means the two are not one: Laravel refuses to create a table that exists, so one
     * is on another connection, or a condition Nexus takes as holding keeps one from being
     * created. The table is then reported and marked as not fully read.
     */
    #[Override]
    public function applyTo(DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $existing = $schema->table($this->table);
        $table = new Table($this->table, $this->migration, $this->location);
        $schema->create($table);

        foreach ($this->operations as $operation) {
            $operation->applyTo($table, $schema, $diagnostics);
        }

        if ($existing !== null) {
            $diagnostics->notice(
                "Table {$this->table} is created while an earlier one of that name still exists: one of them is on another connection, or a condition decides which is created, which Nexus does not follow.",
                $this->location,
            );
            $table->leaveUnread($this->location);
        }
    }
}
