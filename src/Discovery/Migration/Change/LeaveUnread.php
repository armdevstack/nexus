<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Graph\SourceLocation;
use Override;

/**
 * A statement of a migration that Nexus could not read in full, so that the table it changes,
 * or any table when the source does not say which, may differ from the replayed one.
 */
final readonly class LeaveUnread implements SchemaChange
{
    /**
     * @param string|null $table the table the statement changes, null when it may be any
     * @param SourceLocation $location the line Nexus could not read
     */
    public function __construct(
        public ?string $table,
        public SourceLocation $location,
    ) {}

    /**
     * Marks the table as not fully read, or the whole schema when the table is unknown or is
     * not there, as after a rename Nexus could not follow.
     */
    #[Override]
    public function applyTo(DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $table = $this->table === null ? null : $schema->table($this->table);

        if ($table === null) {
            $schema->leaveUnread($this->location);

            return;
        }

        $table->leaveUnread($this->location);
    }
}
