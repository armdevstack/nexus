<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\DropForeignKey;
use Nexus\Laravel\Naming;
use Override;

/**
 * `$table->dropForeign(['user_id'])` drops the key by its generated name; a string names it directly.
 */
final readonly class DropForeignMethod implements BlueprintMethod
{
    /**
     * @param Naming $naming gives the constraint name Laravel generates for a key's columns
     */
    public function __construct(
        private Naming $naming,
    ) {}

    /**
     * `dropForeign()`, which takes the constraint name of the key or its columns.
     */
    #[Override]
    public function names(): array
    {
        return ['dropForeign'];
    }

    /**
     * Drops the foreign key the call names: a string is the constraint name, an array of
     * columns stands for the name Laravel generates, such as posts_user_id_foreign. A name the
     * source does not spell out is reported, and so is a key the table does not have.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $index = $call->argument(0, 'index');
        $columns = $call->stringsOf($index);
        $name = $call->stringOf($index) ?? ($columns === null ? null : $this->naming->foreignKeyName($call->table, $columns));

        if ($name === null) {
            $call->keyNotice('The foreign key passed to dropForeign() cannot be read from the source.');

            return [];
        }

        return [new DropForeignKey($name, $call->location)];
    }
}
