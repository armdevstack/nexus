<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Nexus\Graph\SourceLocation;
use Override;

/**
 * `Schema::table('posts', ...)`, and the calls that change an existing table the same way:
 * `Schema::dropColumns()` and the conditional `Schema::whenTableHasColumn()` family, whose
 * condition is taken to hold.
 */
final readonly class AlterTable implements SchemaChange
{
    /**
     * @param list<TableOperation> $operations the changes the blueprint makes, in the order
     *                                         they run
     * @param string $migration the name of the migration that alters the table
     * @param SourceLocation $location the line of the Schema call
     */
    public function __construct(
        public string $table,
        public array $operations,
        public string $migration,
        public SourceLocation $location,
    ) {}

    /**
     * Applies the operations to the table and records the migration as one that altered it. A
     * table no earlier migration creates is made here, so its columns are still known; it has
     * no creator, which is reported when the schema is collected.
     */
    #[Override]
    public function applyTo(DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $table = $schema->table($this->table);

        if ($table === null) {
            $table = new Table($this->table, null, $this->location);
            $schema->create($table);
        }

        $table->markAlteredBy($this->migration);

        foreach ($this->operations as $operation) {
            $operation->applyTo($table, $schema, $diagnostics);
        }
    }
}
