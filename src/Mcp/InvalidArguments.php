<?php

declare(strict_types=1);

namespace Nexus\Mcp;

use Nexus\NexusException;

/**
 * The arguments of a call are not what the tool takes. The client gets the reason as a failed
 * result, which the model reads to correct the call, not as a protocol error.
 */
final class InvalidArguments extends NexusException
{
    /**
     * A call that leaves out an argument the tool needs.
     */
    public static function missing(string $name): self
    {
        return new self("The argument \"{$name}\" is required.");
    }

    /**
     * A call that gives an argument of another type than the tool takes.
     *
     * @param string $expected what the argument must be, such as "a string"
     */
    public static function mistyped(string $name, string $expected): self
    {
        return new self("The argument \"{$name}\" must be {$expected}.");
    }

    /**
     * A call whose arguments do not go together, with what to give instead.
     */
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    /**
     * A call that gives arguments the tool does not have.
     *
     * @param list<string> $names the arguments it does not have
     * @param list<string> $known those it has
     */
    public static function unknown(array $names, array $known): self
    {
        return new self('The tool takes no argument ' . implode(', ', array_map(static fn(string $name): string => "\"{$name}\"", $names))
            . ($known === [] ? '; it takes none.' : '; it takes ' . implode(', ', $known) . '.'));
    }
}
