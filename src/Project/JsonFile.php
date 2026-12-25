<?php

declare(strict_types=1);

namespace Nexus\Project;

use Closure;
use JsonException;

/**
 * Reads a JSON file that may come from anywhere, such as one a pull request changed: only a
 * regular file is read, never one larger than its format can need, and never nested deeper,
 * so that a hostile file cannot block, fill the memory or exhaust the stack. PHP's warnings
 * become the reason instead of landing in the middle of a report.
 */
final readonly class JsonFile
{
    /**
     * @param int $mebibytes the most the file may hold
     * @param positive-int $depth the nesting json_decode() allows: one for every object or
     *                            list on the way down, and one for the values at the bottom
     *
     * @return mixed what the file holds, with objects as arrays, for the caller to narrow
     *
     * @throws UnreadableJson
     */
    public function read(string $path, int $mebibytes, int $depth): mixed
    {
        if (! is_file($path)) {
            throw file_exists($path) ? UnreadableJson::notRegular() : UnreadableJson::missing();
        }

        if (filesize($path) > $mebibytes * 1024 * 1024) {
            throw UnreadableJson::tooLarge($mebibytes);
        }

        [$json, $warning] = $this->quietly(static fn(): string|false => file_get_contents($path));

        if ($json === false) {
            throw UnreadableJson::unreadable($warning);
        }

        try {
            return json_decode($json, true, $depth, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw $exception->getCode() === JSON_ERROR_DEPTH ? UnreadableJson::tooDeep() : UnreadableJson::invalid($exception);
        }
    }

    /**
     * @template T
     *
     * @param Closure(): T $operation a file system call
     *
     * @return array{T, string|null} what the call returned, and the warning it gave, if any
     */
    private function quietly(Closure $operation): array
    {
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        try {
            $result = $operation();
        } finally {
            restore_error_handler();
        }

        return [$result, $warning];
    }
}
