<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint;

use Nexus\Discovery\Migration\Change\AddForeignKey;
use Nexus\Discovery\Migration\Change\PutColumn;
use Nexus\Discovery\Migration\Change\TableOperation;
use Nexus\Discovery\Migration\Schema\Column;

/**
 * Reads a column definition: its type, `->nullable()` and the foreign key it may declare.
 */
final readonly class ColumnDefinition
{
    /**
     * @param ForeignKeyDefinition $foreignKeys reads what `constrained()`, `references()` and
     *                                          `on()` declare
     */
    public function __construct(
        private ForeignKeyDefinition $foreignKeys,
    ) {}

    /**
     * The column, with its type and whether it allows null, and the foreign key a foreign id
     * column declares. `constrained()` or `references()` on any other column is reported, as
     * Laravel creates no key for it.
     *
     * @param string $type the column type, named as the Blueprint method that creates it,
     *                     such as `string` or `bigIncrements`
     * @param ReferencedKey|null $model the key a foreignIdFor() model points at
     *
     * @return list<TableOperation>
     */
    public function operations(BlueprintCall $call, string $name, string $type, ?ReferencedKey $model = null): array
    {
        $operations = [new PutColumn(new Column($name, $type, $call->isNullable(), $call->location))];
        $foreignKey = $this->foreignKeys->ofColumn($call, $name, $model);

        if ($foreignKey !== null) {
            $operations[] = new AddForeignKey($foreignKey);
        } elseif ($call->foreignKeyCall() === null && ($call->modifier('constrained') !== null || $call->modifier('references') !== null)) {
            $call->keyNotice("{$call->method}('{$name}') declares no foreign key: Laravel keeps constrained(), references() and on() of a column that is not a foreign id as plain attributes. Use foreignId() or \$table->foreign().");
        }

        return $operations;
    }
}
