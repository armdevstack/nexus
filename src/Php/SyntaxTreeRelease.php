<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;

/**
 * Frees a syntax tree without recursion. PHP frees a node from inside the call that frees its
 * parent, so a tree nested tens of thousands of levels deep runs out of C stack and crashes
 * PHP when its last reference goes. Here each node is freed before the nodes inside it, while
 * they are still held, so no release reaches further than one level.
 */
final readonly class SyntaxTreeRelease
{
    /**
     * @param array<mixed> $nodes the nodes and lists of nodes to free, emptied
     */
    public function release(array &$nodes): void
    {
        $all = [];
        $seen = [];
        $pending = [$nodes];
        $nodes = [];

        while ($pending !== []) {
            $value = array_pop($pending);

            if ($value instanceof Node) {
                if (isset($seen[spl_object_id($value)])) {
                    continue;
                }

                $seen[spl_object_id($value)] = true;
                $all[] = $value;
            }

            array_push($pending, ...$this->children($value));
        }

        unset($value, $pending);

        foreach (array_keys($all) as $position) {
            unset($all[$position]);
        }
    }

    /**
     * @return list<mixed> the nodes and lists of nodes directly inside the value
     */
    private function children(mixed $value): array
    {
        $children = is_array($value) ? $value : ($value instanceof Node ? get_object_vars($value) : []);

        return array_values(array_filter($children, static fn(mixed $child): bool => $child instanceof Node || is_array($child)));
    }
}
