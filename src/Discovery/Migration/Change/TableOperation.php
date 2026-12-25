<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;

/**
 * One change a blueprint makes to its table, such as adding a column or dropping a foreign
 * key.
 */
interface TableOperation
{
    /**
     * Applies the change to the table. It may reach other tables through the schema, as a
     * rename does for the foreign keys that point at the table, and reports through the
     * diagnostics what it cannot apply.
     */
    public function applyTo(Table $table, DatabaseSchema $schema, DiagnosticScope $diagnostics): void;
}
