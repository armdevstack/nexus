<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Change;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\Migration\Schema\DatabaseSchema;
use Nexus\Discovery\Migration\Schema\ForeignKey;
use Nexus\Discovery\Migration\Schema\Table;
use Override;

/**
 * Adds the foreign key a definition declares, such as `foreignId('user_id')->constrained()` or
 * `foreign('user_id')->references('id')->on('users')`.
 */
final readonly class AddForeignKey implements TableOperation
{
    /**
     * @param ForeignKey $foreignKey the key, with its constraint name and referenced column
     */
    public function __construct(
        public ForeignKey $foreignKey,
    ) {}

    /**
     * Adds the key to the table, in place of any key already on the same column.
     */
    #[Override]
    public function applyTo(Table $table, DatabaseSchema $schema, DiagnosticScope $diagnostics): void
    {
        $table->addForeignKey($this->foreignKey);
    }
}
