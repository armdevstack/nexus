<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Graph\SourceLocation;
use Override;

/**
 * `Schema::rename('albums', 'galleries')`: the table takes the new name, and the foreign keys
 * that point at it follow.
 */
final readonly class RenameTable implements SchemaChange
{
    /**
     * @param string $migration the name of the migration that renames the table
     * @param SourceLocation $location the line of the Schema call
     */
    public function __construct(
        public string $from,
        public string $to,
        public string $migration,
        public SourceLocation $location,
    ) {}

    /**
     * Renames the table, points the foreign keys that reference it at the new name and records
     * the migration as one that altered it. A table no earlier migration creates is reported.
     */
    #[Override]
    public function applyTo(DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $table = $schema->rename($this->from, $this->to);

        if ($table === null) {
            $diagnostics->notice("Table {$this->from} is renamed to {$this->to}, but no earlier migration creates it.", $this->location);

            return;
        }

        $table->markAlteredBy($this->migration);
    }
}
