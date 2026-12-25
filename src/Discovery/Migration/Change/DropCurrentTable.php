<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Override;

/**
 * `$table->drop()` or `$table->dropIfExists()` inside a blueprint: drops the table the
 * blueprint changes.
 */
final readonly class DropCurrentTable implements TableOperation
{
    /**
     * Removes the table from the schema under the name it has at that point, which an earlier
     * `$table->rename()` in the same blueprint may have changed.
     */
    #[Override]
    public function applyTo(Table $table, DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $schema->drop($table->name());
    }
}
