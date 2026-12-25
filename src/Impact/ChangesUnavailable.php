<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\NexusException;

/**
 * The changes cannot be read: git does not know the base revision, for example, or a change
 * named for `impact --of` stands for nothing Nexus read; `impact` cannot measure anything
 * without them.
 */
final class ChangesUnavailable extends NexusException
{
    /**
     * @param NexusException $reason the failure of the change source, such as
     *                               {@see \Nexus\Project\GitFailed}, whose message it keeps
     */
    public static function because(NexusException $reason): self
    {
        return new self($reason->getMessage(), previous: $reason);
    }

    /**
     * @param string $reason why a named change cannot be placed, with what to name instead
     */
    public static function named(string $reason): self
    {
        return new self($reason);
    }
}
