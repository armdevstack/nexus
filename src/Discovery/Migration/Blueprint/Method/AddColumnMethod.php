<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Blueprint\ColumnDefinition;
use Override;

/**
 * `$table->addColumn('string', 'title')`, the call every column type makes, and
 * `$table->rawColumn('location', 'geography(point)')`, a column of the raw type Laravel gives
 * a definition written in SQL.
 */
final readonly class AddColumnMethod implements BlueprintMethod
{
    /**
     * @param ColumnDefinition $columns reads the column's modifiers and the foreign key it may
     *                                  declare
     */
    public function __construct(
        private ColumnDefinition $columns,
    ) {}

    /**
     * The two generic ways to add a column: by the name of its type, and by a definition
     * written in SQL.
     */
    #[Override]
    public function names(): array
    {
        return ['addColumn', 'rawColumn'];
    }

    /**
     * Puts the column `addColumn()` names, with the type it passes, or the `rawColumn()`
     * column, with the type `raw`; nothing, after a notice, when a name cannot be read.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        [$type, $name] = $call->method === 'addColumn'
            ? [$call->name(0, 'type', what: 'column type'), $call->name(1, 'name')]
            : ['raw', $call->name(0, 'column')];

        if ($type === null || $name === null) {
            return [];
        }

        return $this->columns->operations($call, $name, $type);
    }
}
