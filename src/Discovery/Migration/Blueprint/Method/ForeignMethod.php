<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Blueprint\ForeignKeyDefinition;
use Nexus\Discovery\Migration\Change\AddForeignKey;
use Override;

/**
 * `$table->foreign('user_id')->references('id')->on('users')`.
 */
final readonly class ForeignMethod implements BlueprintMethod
{
    /**
     * @param ForeignKeyDefinition $foreignKeys reads the `references()` and `on()` of the key
     */
    public function __construct(
        private ForeignKeyDefinition $foreignKeys,
    ) {}

    /**
     * `foreign()`, which declares a foreign key on columns apart from their definition.
     */
    #[Override]
    public function names(): array
    {
        return ['foreign'];
    }

    /**
     * Adds the foreign key on the column, under the constraint name `foreign()` passes or the
     * one Laravel generates, when `references()` and `on()` complete it. A key on several
     * columns is reported and not recorded.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $columns = $call->strings(0, 'columns');

        if ($columns === null) {
            $call->keyNotice('The columns passed to foreign() cannot be read from the source.');

            return [];
        }

        if (count($columns) !== 1) {
            $call->keyNotice(sprintf('The foreign key on (%s) spans several columns; Nexus records keys of one column, so it is not recorded.', implode(', ', $columns)));

            return [];
        }

        $foreignKey = $this->foreignKeys->ofForeign($call, $columns[0], $call->optionalName(1, 'name', 'constraint name'));

        return $foreignKey === null ? [] : [new AddForeignKey($foreignKey)];
    }
}
