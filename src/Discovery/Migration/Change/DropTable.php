<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Override;

/**
 * `Schema::drop('posts')` and `Schema::dropIfExists('posts')`: the table leaves the schema.
 */
final readonly class DropTable implements SchemaChange
{
    /**
     * @param string $table the name of the table to drop
     */
    public function __construct(
        public string $table,
    ) {}

    /**
     * Removes the table, with its columns and foreign keys, from the schema; a table the schema
     * does not have changes nothing.
     */
    #[Override]
    public function applyTo(DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $schema->drop($this->table);
    }
}
