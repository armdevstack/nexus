<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * Tells the JSON a column gives an attribute without a cast: what json_encode() writes for the
 * value PDO fetches from a column that is not NULL, as Laravel's connections fetch it, in the
 * types of PHP where the driver has them. The drivers differ: a boolean column gives 0 or 1
 * from MySQL, MariaDB and SQLite, and true or false from PostgreSQL; a YEAR column of MySQL
 * gives a string.
 */
final readonly class ColumnJson
{
    /**
     * The column types every driver fetches as an integer: integers of any size, signed or
     * not, and the ids and foreign ids made of them.
     */
    private const array INTEGERS = [
        'bigIncrements', 'bigInteger', 'foreignId', 'increments', 'integer', 'integerIncrements',
        'mediumIncrements', 'mediumInteger', 'smallIncrements', 'smallInteger', 'tinyIncrements',
        'tinyInteger', 'unsignedBigInteger', 'unsignedInteger', 'unsignedMediumInteger',
        'unsignedSmallInteger', 'unsignedTinyInteger',
    ];

    /**
     * The column types every driver fetches as a float.
     */
    private const array NUMBERS = ['double', 'float'];

    /**
     * The column types every driver fetches as a string: text of any length, the ids and
     * addresses kept as text, the choice of an enum, dates and times as the database writes
     * them, and JSON as its text.
     */
    private const array STRINGS = [
        'char', 'string', 'text', 'tinyText', 'mediumText', 'longText', 'uuid', 'foreignUuid',
        'ulid', 'foreignUlid', 'ipAddress', 'macAddress', 'enum', 'date', 'dateTime', 'dateTimeTz',
        'time', 'timeTz', 'timestamp', 'timestampTz', 'json', 'jsonb',
    ];

    /**
     * The column types the drivers fetch as different scalars, by the name of the driver; a
     * driver missing from a type has no column of it.
     */
    private const array BY_DRIVER = [
        // MySQL, MariaDB and SQLite keep a boolean as a small integer.
        'boolean' => ['mysql' => ScalarValue::Integer, 'mariadb' => ScalarValue::Integer, 'pgsql' => ScalarValue::Boolean, 'sqlite' => ScalarValue::Integer],
        // A decimal keeps its digits in a string, but in SQLite, which stores it as a number.
        'decimal' => ['mysql' => ScalarValue::String, 'mariadb' => ScalarValue::String, 'pgsql' => ScalarValue::String, 'sqlite' => ScalarValue::Number],
        'set' => ['mysql' => ScalarValue::String, 'mariadb' => ScalarValue::String],
        // The YEAR column of MySQL and MariaDB comes as a string; the others keep a year in an integer.
        'year' => ['mysql' => ScalarValue::String, 'mariadb' => ScalarValue::String, 'pgsql' => ScalarValue::Integer, 'sqlite' => ScalarValue::Integer],
        'tsvector' => ['pgsql' => ScalarValue::String],
    ];

    /**
     * The column types Laravel 11 removed, by the type whose column each made, but unsigned.
     */
    private const array REMOVED = [
        'unsignedDecimal' => 'decimal',
        'unsignedDouble' => 'double',
        'unsignedFloat' => 'float',
    ];

    /**
     * @param string $type the Blueprint method that makes the column, as the column node keeps
     *                     it, such as `bigIncrements` or `string`
     *
     * @return FieldValue the JSON of a value of the column that is not NULL, as the driver
     *                    fetches it; unknown for SQL Server, whose driver Nexus does not know,
     *                    for a type the driver has no column of, and for a binary, spatial,
     *                    vector or computed column
     */
    public function of(string $type, DatabaseDriver $driver): FieldValue
    {
        $type = self::REMOVED[$type] ?? $type;

        return match (true) {
            $driver === DatabaseDriver::SqlServer => new UnknownValue(),
            in_array($type, self::INTEGERS, true) => ScalarValue::Integer,
            in_array($type, self::NUMBERS, true) => ScalarValue::Number,
            in_array($type, self::STRINGS, true) => ScalarValue::String,
            default => self::BY_DRIVER[$type][$driver->value] ?? new UnknownValue(),
        };
    }
}
