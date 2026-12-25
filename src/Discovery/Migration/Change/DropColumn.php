<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Nexus\Graph\SourceLocation;
use Override;

/**
 * Drops a column, as `dropColumn()`, `Schema::dropColumns()` and the drop shortcuts such as
 * `dropTimestamps()` do.
 */
final readonly class DropColumn implements TableOperation
{
    /**
     * @param string $column the name of the column to drop
     * @param SourceLocation $location the line of the call that drops it
     */
    public function __construct(
        public string $column,
        public SourceLocation $location,
    ) {}

    /**
     * Removes the column and the foreign key on it from the table, and records it as dropped,
     * whether or not the table had it.
     */
    #[Override]
    public function applyTo(Table $table, DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $table->dropColumn($this->column, $this->location);
    }
}
