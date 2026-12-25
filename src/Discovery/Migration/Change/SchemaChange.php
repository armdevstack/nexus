<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;

/**
 * One Schema facade call of a migration, such as `Schema::create()` or `Schema::rename()`, as
 * it changes the schema the migrations are replayed into.
 */
interface SchemaChange
{
    /**
     * Applies the call to the schema as it stands after the earlier calls, reporting what
     * cannot be applied, such as a rename of a table no earlier migration creates.
     */
    public function applyTo(DatabaseSchema $schema, DiagnosticScope $diagnostics): void;
}
