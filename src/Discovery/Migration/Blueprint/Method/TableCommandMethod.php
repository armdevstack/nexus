<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\DropCurrentTable;
use Nexus\Discovery\Migration\Change\RenameCurrentTable;
use Override;

/**
 * `$table->rename('new_name')`, `$table->drop()` and `$table->dropIfExists()` inside a blueprint.
 */
final readonly class TableCommandMethod implements BlueprintMethod
{
    /**
     * The blueprint commands that act on the table itself rather than on its columns.
     */
    #[Override]
    public function names(): array
    {
        return ['rename', 'drop', 'dropIfExists'];
    }

    /**
     * Renames or drops the table the blueprint changes; a new name the source does not spell
     * out is reported, and the table keeps its name.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        if ($call->method !== 'rename') {
            return [new DropCurrentTable()];
        }

        $to = $call->string(0, 'to');

        if ($to === null) {
            $call->notice('The new table name passed to rename() cannot be read from the source.');

            return [];
        }

        return [new RenameCurrentTable($to)];
    }
}
