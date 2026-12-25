<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Override;

/**
 * `$table->rename('new_name')` inside a blueprint: renames the table the blueprint changes.
 */
final readonly class RenameCurrentTable implements TableOperation
{
    /**
     * @param string $to the new table name
     */
    public function __construct(
        public string $to,
    ) {}

    /**
     * Renames the table in the schema and points the foreign keys that reference it at the new
     * name; the blueprint's later operations change the same table under that name.
     */
    #[Override]
    public function applyTo(Table $table, DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $schema->rename($table->name(), $this->to);
    }
}
