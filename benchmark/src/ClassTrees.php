<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

/**
 * One version of a class, trait, interface or enum as the oracle compares it.
 */
final readonly class ClassTrees
{
    /**
     * @param array<string, string> $methods the tree of each method, by lowercase name
     * @param string $body the trees of the declaration and the other members, in a fixed order
     * @param array<string, true> $bodiless the methods without a body, by lowercase name
     */
    public function __construct(
        public array $methods,
        public string $body,
        public array $bodiless = [],
    ) {}

    /**
     * @return list<string> the methods, by lowercase name, that are new or whose tree differs
     *                      from the earlier version
     */
    public function changedFrom(?self $earlier): array
    {
        $changed = array_filter($this->methods, static fn(string $tree, string $method): bool => ($earlier->methods[$method] ?? null) !== $tree, ARRAY_FILTER_USE_BOTH);

        return array_map(strval(...), array_keys($changed));
    }
}
