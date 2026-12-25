<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\NexusException;

/**
 * A PHP file Nexus cannot turn into a syntax tree, with the line to report it at. Whoever
 * reads the file reports it as a diagnostic or leaves the file out, and the analysis goes on.
 */
final class UnparsableFile extends NexusException
{
    private function __construct(
        string $message,
        public readonly int $sourceLine,
    ) {
        parent::__construct($message);
    }

    /**
     * The file cannot be read from the disk; reported at its first line.
     */
    public static function unreadable(): self
    {
        return new self('The file is not readable.', 1);
    }

    /**
     * php-parser cannot parse the code.
     *
     * @param string $reason php-parser's message, without the line
     * @param int $line where the error is, or below 1 when php-parser does not know; the first
     *                  line is reported then
     */
    public static function syntaxError(string $reason, int $line): self
    {
        return new self("PHP syntax error: {$reason}", max($line, 1));
    }

    /**
     * The code nests deeper than `$limit` levels at the line; the file is not read, so that
     * PHP cannot crash on it ({@see NestingLimit}).
     */
    public static function nestedTooDeep(int $limit, int $line): self
    {
        return new self(sprintf('The code nests more than %s levels deep here; Nexus does not read the file, so that PHP cannot crash on it.', number_format($limit)), max($line, 1));
    }

    /**
     * The code parses, but PHP would refuse to compile it, as resolving its names shows: two
     * imports under one alias, for example.
     *
     * @param string $reason php-parser's message, without the line
     */
    public static function compileError(string $reason, int $line): self
    {
        return new self("PHP compile error: {$reason}", max($line, 1));
    }
}
