<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Blueprint\Method;

use Nexus\Discovery\Migration\Blueprint\BlueprintCall;
use Nexus\Discovery\Migration\Blueprint\BlueprintMethod;
use Nexus\Discovery\Migration\Blueprint\ColumnDefinition;
use Override;

/**
 * `$table->string('title')` and every other method named after a column type.
 */
final readonly class ColumnTypeMethod implements BlueprintMethod
{
    private const array TYPES = [
        'bigIncrements', 'bigInteger', 'binary', 'boolean', 'char', 'computed', 'date', 'dateTime',
        'dateTimeTz', 'decimal', 'double', 'enum', 'float', 'foreignId', 'foreignUlid', 'foreignUuid',
        'geography', 'geometry', 'geometryCollection', 'increments', 'integer', 'integerIncrements',
        'ipAddress', 'json', 'jsonb', 'lineString', 'longText', 'macAddress', 'mediumIncrements',
        'mediumInteger', 'mediumText', 'multiLineString', 'multiPoint', 'multiPolygon', 'point',
        'polygon', 'set', 'smallIncrements', 'smallInteger', 'string', 'text', 'time', 'timeTz',
        'timestamp', 'timestampTz', 'tinyIncrements', 'tinyInteger', 'tinyText', 'tsvector', 'ulid',
        'unsignedBigInteger', 'unsignedDecimal', 'unsignedDouble', 'unsignedFloat', 'unsignedInteger',
        'unsignedMediumInteger', 'unsignedSmallInteger', 'unsignedTinyInteger', 'uuid', 'vector', 'year',
    ];

    /**
     * The column a type names when the call passes none.
     */
    private const array DEFAULT_NAMES = [
        'ipAddress' => 'ip_address',
        'macAddress' => 'mac_address',
        'ulid' => 'ulid',
        'uuid' => 'uuid',
    ];

    /**
     * @param ColumnDefinition $columns reads the column's modifiers and the foreign key it may
     *                                  declare
     */
    public function __construct(
        private ColumnDefinition $columns,
    ) {}

    /**
     * Every Blueprint column type Nexus knows, each method named after the type it creates,
     * the foreign id types included.
     */
    #[Override]
    public function names(): array
    {
        return self::TYPES;
    }

    /**
     * Puts a column whose type is the method's name, with the foreign key a `foreignId()`,
     * `foreignUuid()` or `foreignUlid()` column declares. `uuid()`, `ulid()`, `ipAddress()` and
     * `macAddress()` without a name get Laravel's default one; any other type needs a name.
     */
    #[Override]
    public function operations(BlueprintCall $call): array
    {
        $name = $call->name(0, 'column', self::DEFAULT_NAMES[$call->method] ?? null);

        return $name === null ? [] : $this->columns->operations($call, $name, $call->method);
    }
}
