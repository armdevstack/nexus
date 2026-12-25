<?php

declare(strict_types=1);

namespace Nexus\Mcp;

use JsonException;

/**
 * How the server writes and reads JSON: one message is one line, so nothing is pretty-printed.
 */
final class Json
{
    private const int FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /**
     * The value on one line: JSON escapes every line break inside a string.
     */
    public static function encode(mixed $value): string
    {
        return json_encode($value, self::FLAGS);
    }

    /**
     * @return mixed the value the JSON holds, objects as arrays
     *
     * @throws JsonException for text that is no JSON
     */
    public static function decode(string $json): mixed
    {
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
