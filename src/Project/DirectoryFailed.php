<?php

declare(strict_types=1);

namespace Nexus\Project;

use Nexus\NexusException;

/**
 * A directory that Nexus writes in the project cannot be created, removed or put in place.
 */
final class DirectoryFailed extends NexusException
{
    /**
     * @param string $action what Nexus tried, such as "create" or "remove"
     * @param string|null $warning the warning PHP gave, which says why
     */
    public static function because(string $action, string $path, ?string $warning): self
    {
        return new self("Cannot {$action} {$path}" . ($warning === null ? '.' : ": {$warning}"));
    }
}
