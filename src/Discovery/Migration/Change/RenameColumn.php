<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Nexus\Graph\SourceLocation;
use Override;

/**
 * `$table->renameColumn('from', 'to')`: the column, its own foreign key and the keys of the
 * schema that point at it take the new name, as they do in the database.
 */
final readonly class RenameColumn implements TableOperation
{
    /**
     * @param string $from the column's current name
     * @param string $to the new name
     * @param SourceLocation $location the line of the call that renames it
     */
    public function __construct(
        public string $from,
        public string $to,
        public SourceLocation $location,
    ) {}

    /**
     * Renames the column where it stands, then points every foreign key that references it at
     * the new name; for a column the table does not have, only those keys change. The old
     * name is recorded as renamed either way.
     */
    #[Override]
    public function applyTo(Table $table, DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $table->renameColumn($this->from, $this->to, $this->location);
        $schema->renameReferencedColumn($table->name(), $this->from, $this->to);
    }
}
