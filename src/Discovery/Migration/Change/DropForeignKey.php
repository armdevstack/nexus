<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\Table;
use Nexus\Graph\SourceLocation;
use Override;

/**
 * Drops a foreign key by its constraint name, as `dropForeign()` and `dropForeignIdFor()` do.
 */
final readonly class DropForeignKey implements TableOperation
{
    /**
     * @param string $name the constraint name, as passed or as Laravel generates it
     * @param SourceLocation $location the line of the call, for the notice when the key does
     *                                 not exist
     */
    public function __construct(
        public string $name,
        public SourceLocation $location,
    ) {}

    /**
     * Removes the key with that name from the table, or reports that the table has none.
     */
    #[Override]
    public function applyTo(Table $table, DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        if (! $table->dropForeignKey($this->name)) {
            $diagnostics->notice(
                "Foreign key {$this->name} is dropped, but {$table->name()} has no foreign key with that name.",
                $this->location,
            );
        }
    }
}
