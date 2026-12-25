<?php

declare(strict_types=1);

namespace Nexus\Project;

use JsonException;
use Nexus\NexusException;

/**
 * A JSON file Nexus reads, such as a baseline, is missing, not a regular file, too large, or
 * not JSON at all. The message is the reason alone, for the reader of the file to name it.
 */
final class UnreadableJson extends NexusException
{
    /**
     * Nothing is at the path, or a symbolic link there leads nowhere.
     */
    public static function missing(): self
    {
        return new self('there is no such file');
    }

    /**
     * A directory, a pipe or a device, which could block or never end.
     */
    public static function notRegular(): self
    {
        return new self('it is not a regular file');
    }

    /**
     * @param int $mebibytes the most the file may hold
     */
    public static function tooLarge(int $mebibytes): self
    {
        return new self("it is larger than {$mebibytes} MiB");
    }

    /**
     * @param string|null $warning the warning PHP gave, which says why
     */
    public static function unreadable(?string $warning): self
    {
        return new self('it cannot be read' . ($warning === null ? '' : ": {$warning}"));
    }

    /**
     * The file nests deeper than its format: a value where a list of text belongs, or worse.
     */
    public static function tooDeep(): self
    {
        return new self('it nests deeper than its format');
    }

    /**
     * The file is not JSON, with what PHP says is wrong; PHP 8.6 adds where.
     */
    public static function invalid(JsonException $exception): self
    {
        return new self('it is not valid JSON: ' . lcfirst(rtrim($exception->getMessage(), '.')));
    }
}
