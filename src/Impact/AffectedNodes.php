<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\NodeKind;

/**
 * The affected nodes of one impact analysis while they are collected, keeping the best path
 * to each node.
 */
final class AffectedNodes
{
    /**
     * @var array<string, Affected> by node id
     */
    private array $affected = [];

    /**
     * Adds a path to a node, unless the path already found to it is as good or better: more
     * confident, or as confident and no longer.
     */
    public function add(Affected $candidate): void
    {
        $current = $this->affected[$candidate->node->id->value] ?? null;

        if ($current === null || $candidate->isBetterThan($current)) {
            $this->affected[$candidate->node->id->value] = $candidate;
        }
    }

    /**
     * @return list<Affected> the affected nodes of the kind, in the order first reached
     */
    public function ofKind(NodeKind $kind): array
    {
        return array_values(array_filter($this->affected, static fn(Affected $affected): bool => $affected->node->kind === $kind));
    }

    /**
     * @return list<Affected> by kind, in the order of {@see NodeKind}, then by id
     */
    public function all(): array
    {
        $order = array_flip(array_map(static fn(NodeKind $kind): string => $kind->value, NodeKind::cases()));
        $affected = array_values($this->affected);
        usort($affected, static fn(Affected $a, Affected $b): int => [$order[$a->node->kind->value], $a->node->id->value] <=> [$order[$b->node->kind->value], $b->node->id->value]);

        return $affected;
    }
}
