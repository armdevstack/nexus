<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Node;
use Nexus\Graph\SourceLocation;

/**
 * The table a model maps to as the migrations leave it, with its columns, which a contract
 * check holds the columns the model needs against.
 */
final readonly class ModelTable
{
    /**
     * @param Node $table the table, which a migration creates
     * @param array<string, Node> $columns the columns it has, by name
     */
    public function __construct(
        public Node $table,
        public array $columns,
    ) {}

    /**
     * Whether the replayed table has no column of that name.
     */
    public function lacks(string $column): bool
    {
        return ! isset($this->columns[$column]);
    }

    /**
     * @return Node|null the column of that name, which keeps its type and whether it allows
     *                   null; null when the replayed table has none
     */
    public function column(string $name): ?Node
    {
        return $this->columns[$name] ?? null;
    }

    /**
     * Why the table may have columns the replay does not know; null when Nexus read every
     * change the migrations make to it.
     *
     * @param SourceLocation|null $at where to report it, such as the model that needs a column
     */
    public function doubt(?SourceLocation $at): ?Doubt
    {
        $unread = $this->table->attributes['unread'] ?? null;

        return is_string($unread)
            ? new Doubt("Nexus could not read every change the migrations make to {$this->table->label}, at {$unread} for one, so the table may have columns it does not know.", $at)
            : null;
    }
}
