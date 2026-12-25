<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\DropColumn;
use Nexus\Discovery\Migration\Change\DropForeignKey;
use Nexus\Laravel\Eloquent;
use Nexus\Laravel\Naming;
use Override;

/**
 * dropForeignIdFor() drops the foreign key of a foreignIdFor() column;
 * dropConstrainedForeignIdFor() drops the column too.
 */
final readonly class DropForeignIdForMethod implements BlueprintMethod
{
    /**
     * @param Eloquent $eloquent reads the foreign key column of the model, such as user_id
     * @param Naming $naming gives the constraint name Laravel generates for that column
     */
    public function __construct(
        private Eloquent $eloquent,
        private Naming $naming,
    ) {}

    /**
     * The two ways to undo a `foreignIdFor()`: drop its foreign key, or drop the column with
     * its key.
     */
    #[Override]
    public function names(): array
    {
        return ['dropForeignIdFor', 'dropConstrainedForeignIdFor'];
    }

    /**
     * Drops the foreign key of the model's column, found by the name Laravel generates for it,
     * or, for `dropConstrainedForeignIdFor()`, the column with its key. The column is the one
     * passed, else the model's foreign key, such as user_id for User. A model the source does
     * not name with `::class` is reported.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $model = $call->className(0, 'model');

        if ($model === null) {
            // Only dropConstrainedForeignIdFor() drops a column; the other drops a key alone.
            $message = "The model passed to {$call->method}() is not a ::class literal.";
            $call->method === 'dropConstrainedForeignIdFor' ? $call->notice($message) : $call->keyNotice($message);

            return [];
        }

        $column = $call->name(1, 'column', $this->eloquent->foreignKey($call->classes, $model));

        if ($column === null) {
            return [];
        }

        if ($call->method === 'dropConstrainedForeignIdFor') {
            return [new DropColumn($column, $call->location)];
        }

        return [new DropForeignKey($this->naming->foreignKeyName($call->table, [$column]), $call->location)];
    }
}
