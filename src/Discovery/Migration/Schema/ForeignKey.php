<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Schema;

use Nexus\Graph\Confidence;
use Nexus\Graph\SourceLocation;

/**
 * A foreign key from one column to the column it references, with how sure Nexus is of the
 * target: certain when the migration names the referenced table, inferred when `constrained()`
 * leaves it to Laravel's convention or to the model of a `foreignIdFor()`.
 */
final readonly class ForeignKey
{
    /**
     * @param string $name the constraint name, explicit or the one Laravel generates
     */
    public function __construct(
        public string $name,
        public string $column,
        public string $referencedTable,
        public string $referencedColumn,
        public Confidence $confidence,
        public SourceLocation $location,
    ) {}

    /**
     * The same key on its column's new name, after the column is renamed.
     */
    public function withColumn(string $column): self
    {
        return new self($this->name, $column, $this->referencedTable, $this->referencedColumn, $this->confidence, $this->location);
    }

    /**
     * The same key pointing at the referenced table's new name, after the table is renamed.
     */
    public function withReferencedTable(string $table): self
    {
        return new self($this->name, $this->column, $table, $this->referencedColumn, $this->confidence, $this->location);
    }

    /**
     * The same key pointing at the referenced column's new name, after the column is renamed.
     */
    public function withReferencedColumn(string $column): self
    {
        return new self($this->name, $this->column, $this->referencedTable, $column, $this->confidence, $this->location);
    }
}
