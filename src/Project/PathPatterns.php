<?php

declare(strict_types=1);

namespace Nexus\Project;

/**
 * Paths of the project, each relative to the root with `/`, that name a file or a directory,
 * where `*` stands for any part of one name and `?` for one character of it, as in a shell:
 * `app/Legacy` or `app/Models/Archived*.php`. A pattern matches a file when it matches the
 * file or a directory the file is in.
 */
final readonly class PathPatterns
{
    /**
     * @param list<string> $patterns without `./` in front or `/` at the end
     */
    public function __construct(
        public array $patterns = [],
    ) {}

    /**
     * Whether a pattern matches the file or a directory it is in.
     *
     * @param string $file relative to the root, with `/`
     */
    public function matches(string $file): bool
    {
        $path = '';

        foreach (explode('/', $file) as $name) {
            $path = $path === '' ? $name : "{$path}/{$name}";

            if ($this->matchesPath($path)) {
                return true;
            }
        }

        return false;
    }

    private function matchesPath(string $path): bool
    {
        // A backslash is part of a name, never an escape, and `*` stays within one name.
        return array_any($this->patterns, static fn(string $pattern): bool => fnmatch($pattern, $path, FNM_PATHNAME | FNM_NOESCAPE));
    }
}
