<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\DropColumn;
use Override;

/**
 * `$table->dropColumn('a', 'b')`, `$table->dropColumn(['a', 'b'])` and dropConstrainedForeignId().
 */
final readonly class DropColumnMethod implements BlueprintMethod
{
    /**
     * `dropColumn()`, and `dropConstrainedForeignId()`, which drops a column together with its
     * foreign key.
     */
    #[Override]
    public function names(): array
    {
        return ['dropColumn', 'dropConstrainedForeignId'];
    }

    /**
     * Drops each column named, passed one by one or in an array, and the foreign key on it; a
     * name the source does not spell out is reported and skipped.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $operations = [];

        foreach ($call->arguments() as $argument) {
            $names = $call->stringsOf($argument);

            if ($names === null) {
                $call->notice("A column name passed to {$call->method}() cannot be read from the source.");

                continue;
            }

            foreach ($names as $name) {
                $operations[] = new DropColumn($name, $call->location);
            }
        }

        return $operations;
    }
}
