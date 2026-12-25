<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Graph\SourceLocation;
use Override;

/**
 * A raw SQL statement of a migration that may change the columns of a table, such as
 * `DB::statement('ALTER TABLE posts ...')`, which Nexus does not replay: the tables it names
 * are marked as not fully read, or every table when the source does not spell it out.
 */
final readonly class RunStatement implements SchemaChange
{
    /**
     * @param string|null $sql the statement, null when the source does not spell it out
     * @param SourceLocation $location the line of the call
     */
    public function __construct(
        public ?string $sql,
        public SourceLocation $location,
    ) {}

    /**
     * Marks every table the statement names as not fully read, or the whole schema when the
     * source does not spell the statement out. No pattern is built from the project's text.
     */
    #[Override]
    public function applyTo(DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        if ($this->sql === null) {
            $schema->leaveUnread($this->location);

            return;
        }

        foreach ($schema->namedIn($this->sql) as $table) {
            $table->leaveUnread($this->location);
        }
    }
}
