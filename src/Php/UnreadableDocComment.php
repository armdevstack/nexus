<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\NexusException;

/**
 * A doc comment Nexus does not parse, so that a hostile one cannot exhaust the memory or the
 * stack of PHP.
 */
final class UnreadableDocComment extends NexusException
{
    /**
     * The comment is longer than `$limit` bytes.
     */
    public static function tooLong(int $limit): self
    {
        return new self(sprintf('it is longer than %s bytes, so Nexus does not parse it.', number_format($limit)));
    }

    /**
     * The comment nests brackets deeper than `$limit` levels.
     */
    public static function nestedTooDeep(int $limit): self
    {
        return new self(sprintf('it nests brackets more than %s levels deep, so Nexus does not parse it.', number_format($limit)));
    }
}
