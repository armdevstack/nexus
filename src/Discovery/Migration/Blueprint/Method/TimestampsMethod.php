<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Change\PutColumn;
use Nexus\Discovery\Migration\Schema\Column;
use Override;

/**
 * `$table->timestamps()` adds created_at and updated_at, both nullable timestamps.
 */
final readonly class TimestampsMethod implements BlueprintMethod
{
    private const array TYPES = [
        'timestamps' => 'timestamp',
        'nullableTimestamps' => 'timestamp',
        'timestampsTz' => 'timestampTz',
        'nullableTimestampsTz' => 'timestampTz',
        'datetimes' => 'dateTime',
    ];

    /**
     * `timestamps()` and its variants: the Tz forms, the nullable aliases and `datetimes()`.
     */
    #[Override]
    public function names(): array
    {
        return array_keys(self::TYPES);
    }

    /**
     * Puts created_at and updated_at as nullable columns of the variant's type: `timestamp`,
     * `timestampTz` or `dateTime`.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $type = self::TYPES[$call->method] ?? null;

        if ($type === null) {
            return [];
        }

        return [
            new PutColumn(new Column('created_at', $type, true, $call->location)),
            new PutColumn(new Column('updated_at', $type, true, $call->location)),
        ];
    }
}
