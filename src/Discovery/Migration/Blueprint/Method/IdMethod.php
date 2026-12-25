<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Blueprint\ColumnDefinition;
use Override;

/**
 * `$table->id()` adds id, an auto-incrementing big integer key; `$table->id('post_id')` names
 * it.
 */
final readonly class IdMethod implements BlueprintMethod
{
    /**
     * @param ColumnDefinition $columns reads the column's modifiers
     */
    public function __construct(
        private ColumnDefinition $columns,
    ) {}

    /**
     * `id()`, Laravel's shortcut for `bigIncrements('id')`.
     */
    #[Override]
    public function names(): array
    {
        return ['id'];
    }

    /**
     * Puts the key column with the type `bigIncrements`, named id unless the call names
     * another.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $name = $call->name(0, 'column', 'id');

        return $name === null ? [] : $this->columns->operations($call, $name, 'bigIncrements');
    }
}
