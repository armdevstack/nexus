<?php

declare(strict_types=1);

namespace Nexus\Check;

use Nexus\NexusException;
use Nexus\Project\UnreadableJson;

/**
 * A baseline file cannot be read, holds something other than a baseline, or cannot be
 * written.
 */
final class BaselineFailed extends NexusException
{
    /**
     * @param UnreadableJson $reason why the file cannot be read as JSON
     */
    public static function unreadable(string $path, UnreadableJson $reason): self
    {
        return new self("Cannot read the baseline {$path}: {$reason->getMessage()}.", previous: $reason);
    }

    /**
     * @param string $reason what is wrong with the file, such as "finding 3 has no subject"
     */
    public static function invalid(string $path, string $reason): self
    {
        return new self("The baseline {$path} is not one Nexus can use: {$reason}.");
    }

    /**
     * @param string|null $warning the warning PHP gave, which says why
     */
    public static function cannotWrite(string $path, ?string $warning): self
    {
        return new self("Cannot write the baseline {$path}" . ($warning === null ? '.' : ": {$warning}"));
    }
}
