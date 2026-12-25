<?php

declare(strict_types=1);

namespace Nexus\Graph;

use Override;
use Stringable;

/**
 * Where something is in the source of the project, such as the line that declares a column or
 * the first line a change touched.
 */
final readonly class SourceLocation implements Stringable
{
    /**
     * @param string $file the file relative to the project root, with `/`
     * @param int $line the line, counted from 1
     */
    public function __construct(
        public string $file,
        public int $line,
    ) {}

    /**
     * The location a string such as `app/Models/Post.php:12` names, as a node attribute keeps
     * one; null for any other string.
     */
    public static function parse(string $location): ?self
    {
        $colon = strrpos($location, ':');
        $line = $colon === false ? '' : substr($location, $colon + 1);

        return $colon === false || $colon === 0 || ! ctype_digit($line) || (int) $line < 1 ? null : new self(substr($location, 0, $colon), (int) $line);
    }

    /**
     * The location as reports show it, such as `app/Models/Post.php:12`.
     */
    #[Override]
    public function __toString(): string
    {
        return "{$this->file}:{$this->line}";
    }
}
