<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\RenameColumn;
use Override;

/**
 * `$table->renameColumn('from', 'to')` renames a column; its own foreign key and the keys that
 * point at it follow the new name.
 */
final readonly class RenameColumnMethod implements BlueprintMethod
{
    /**
     * `renameColumn()`, the one Blueprint method that renames a column.
     */
    #[Override]
    public function names(): array
    {
        return ['renameColumn'];
    }

    /**
     * Renames the column; nothing, after a notice, when either name cannot be read from the
     * source.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $from = $call->name(0, 'from');
        $to = $call->name(1, 'to');

        if ($from === null || $to === null) {
            return [];
        }

        return [new RenameColumn($from, $to, $call->location)];
    }
}
