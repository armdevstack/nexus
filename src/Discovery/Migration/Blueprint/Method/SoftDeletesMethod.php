<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\PutColumn;
use Nexus\Discovery\Migration\Schema\Column;
use Override;

/**
 * `$table->softDeletes()` adds deleted_at, a nullable timestamp; a name passed replaces
 * deleted_at.
 */
final readonly class SoftDeletesMethod implements BlueprintMethod
{
    private const array TYPES = [
        'softDeletes' => 'timestamp',
        'softDeletesTz' => 'timestampTz',
        'softDeletesDatetime' => 'dateTime',
    ];

    /**
     * `softDeletes()` and its variants that keep the time with its time zone or as a datetime.
     */
    #[Override]
    public function names(): array
    {
        return array_keys(self::TYPES);
    }

    /**
     * Puts the soft delete column, deleted_at unless the call names another, as a nullable
     * `timestamp`, `timestampTz` or `dateTime`.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $type = self::TYPES[$call->method] ?? null;
        $name = $type === null ? null : $call->name(0, 'column', 'deleted_at');

        return $type === null || $name === null ? [] : [new PutColumn(new Column($name, $type, true, $call->location))];
    }
}
