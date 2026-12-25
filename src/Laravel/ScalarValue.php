<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * A JSON value of one type, as `json_encode()` writes a PHP string, int, float, bool or null.
 */
enum ScalarValue: string implements FieldValue
{
    case String = 'string';
    case Integer = 'integer';
    case Number = 'number';
    case Boolean = 'boolean';
    case Null = 'null';

    /**
     * The JSON type: `string`, `integer`, `number`, `boolean` or `null`.
     */
    #[Override]
    public function key(): string
    {
        return $this->value;
    }
}
