<?php

declare(strict_types=1);

namespace Nexus\Check;

use Nexus\NexusException;
use Nexus\Project\UnreadableJson;

/**
 * The settings file of a project cannot be read, or sets something Nexus does not know, such
 * as a check that does not exist. Nexus stops rather than run with settings it got wrong.
 */
final class InvalidSettings extends NexusException
{
    /**
     * @param UnreadableJson $reason why the file cannot be read as JSON
     */
    public static function unreadable(string $file, UnreadableJson $reason): self
    {
        return new self("Cannot read the settings in {$file}: {$reason->getMessage()}.", previous: $reason);
    }

    /**
     * The file is a symbolic link to a file outside the project, which a checked-out project
     * could point anywhere on the disk.
     */
    public static function linkedOutside(string $file): self
    {
        return new self("Cannot read the settings in {$file}: it leads outside the project.");
    }

    /**
     * @param string $reason what is wrong, such as "check.skip-checks names no check foo"
     */
    public static function because(string $file, string $reason): self
    {
        return new self("Cannot use the settings in {$file}: {$reason}.");
    }
}
