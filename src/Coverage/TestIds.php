<?php

declare(strict_types=1);

namespace Nexus\Coverage;

/**
 * The ids of the tests a coverage report names, each kept as one string however many lines
 * name it, so a report of thousands of tests stays small in memory.
 */
final class TestIds
{
    /**
     * @var array<string, string>
     */
    private array $ids = [];

    /**
     * @param list<string> $ids
     *
     * @return list<string> the same ids, each the one string kept for it
     */
    public function share(array $ids): array
    {
        return array_map(fn(string $id): string => $this->ids[$id] ??= $id, $ids);
    }

    /**
     * @return list<string> every id shared so far, each once, in the order first shared
     */
    public function all(): array
    {
        return array_values($this->ids);
    }
}
