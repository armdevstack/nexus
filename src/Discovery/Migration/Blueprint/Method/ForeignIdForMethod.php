<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Blueprint\ColumnDefinition;
use Nexus\Discovery\Migration\Blueprint\ReferencedKey;
use Nexus\Laravel\Eloquent;
use Override;

/**
 * `$table->foreignIdFor(User::class)` adds user_id, pointing at the model's table and key.
 */
final readonly class ForeignIdForMethod implements BlueprintMethod
{
    /**
     * @param ColumnDefinition $columns reads the column's modifiers and its foreign key
     * @param Eloquent $eloquent reads the model's foreign key name, table, key and key type
     */
    public function __construct(
        private ColumnDefinition $columns,
        private Eloquent $eloquent,
    ) {}

    /**
     * `foreignIdFor()`, which types the column after the model's key, and `foreignUuidFor()`
     * and `foreignUlidFor()`, which name the type themselves.
     */
    #[Override]
    public function names(): array
    {
        return ['foreignIdFor', 'foreignUuidFor', 'foreignUlidFor'];
    }

    /**
     * Puts the column for the model, named as passed or as the model's foreign key, with the
     * foreign key `constrained()` declares pointing at the model's table and key unless it
     * names others. A model the source does not name with `::class` is reported.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $model = $call->className(0, 'model');

        if ($model === null) {
            $call->notice("The model passed to {$call->method}() is not a ::class literal.");

            return [];
        }

        $column = $call->name(1, 'column', $this->eloquent->foreignKey($call->classes, $model));

        if ($column === null) {
            return [];
        }

        $key = new ReferencedKey(
            $this->eloquent->table($call->classes, $model)->table,
            $this->eloquent->keyName($call->classes, $model),
        );

        return $this->columns->operations($call, $column, $this->type($call, $model), $key);
    }

    /**
     * Blueprint::foreignIdFor(): an id column for an integer key, else a ULID or UUID column;
     * foreignUuidFor() and foreignUlidFor() name the type themselves.
     */
    private function type(BlueprintCall $call, string $model): string
    {
        return match (true) {
            $call->method === 'foreignUuidFor' => 'foreignUuid',
            $call->method === 'foreignUlidFor' => 'foreignUlid',
            in_array($this->eloquent->keyType($call->classes, $model), ['int', 'integer'], true) => 'foreignId',
            $this->eloquent->hasUlids($call->classes, $model) => 'foreignUlid',
            default => 'foreignUuid',
        };
    }
}
