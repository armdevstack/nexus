<?php

declare(strict_types=1);

namespace Nexus\Php;

use Closure;

/**
 * The syntax trees of the files a run read most lately, so that the readers that look at the
 * same model, its traits and its parents again do not parse them again. A file is known by its
 * content, so a changed file is parsed anew. The cache is bounded by count and by the size of
 * the source, the least lately used tree going first, since a tree takes far more memory than
 * its source; a file too large for the cache is parsed each time.
 */
final class ParsedFiles
{
    private const int MAX_FILES = 128;

    private const int MAX_SOURCE_BYTES = 512 * 1024;

    /**
     * @var array<string, ParsedCode> content hash => tree, the most lately used last
     */
    private array $trees = [];

    /**
     * @var array<string, int> content hash => the size of the source
     */
    private array $sizes = [];

    private int $bytes = 0;

    /**
     * The tree of the code: the one kept for the same code, or the one the parser gives,
     * which is then kept.
     *
     * @param Closure(string): ParsedCode $parse parses the code, names resolved
     *
     * @throws UnparsableFile from the parser
     */
    public function parsed(string $code, Closure $parse): ParsedCode
    {
        $key = hash('xxh128', $code);
        $tree = $this->trees[$key] ?? null;

        if ($tree !== null) {
            // Moved to the end, as the most lately used.
            unset($this->trees[$key]);
            $this->trees[$key] = $tree;

            return $tree;
        }

        $tree = $parse($code);

        if (strlen($code) <= self::MAX_SOURCE_BYTES) {
            $this->keep($key, $tree, strlen($code));
        }

        return $tree;
    }

    private function keep(string $key, ParsedCode $tree, int $size): void
    {
        $this->trees[$key] = $tree;
        $this->sizes[$key] = $size;
        $this->bytes += $size;

        while (count($this->trees) > self::MAX_FILES || $this->bytes > self::MAX_SOURCE_BYTES) {
            $oldest = array_key_first($this->trees);
            $this->bytes -= $this->sizes[$oldest];
            unset($this->trees[$oldest], $this->sizes[$oldest]);
        }
    }
}
