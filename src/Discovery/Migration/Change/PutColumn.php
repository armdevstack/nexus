<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\Column;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Override;

/**
 * A column definition such as `$table->string('title')`: adds the column, or replaces the one
 * of the same name, as a definition ending in `change()` does.
 */
final readonly class PutColumn implements TableOperation
{
    /**
     * @param Column $column the column as its definition states it
     */
    public function __construct(
        public Column $column,
    ) {}

    /**
     * Puts the column into the table: a new one goes last, one with the same name is replaced
     * where it stands.
     */
    #[Override]
    public function applyTo(Table $table, DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $table->putColumn($this->column);
    }
}
