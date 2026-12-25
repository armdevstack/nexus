<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Schema;

use Nexus\Graph\SourceLocation;

/**
 * A column of the replayed schema, as the last definition that put it there states it.
 */
final readonly class Column
{
    /**
     * @param string $type the Blueprint method that defines the column, such as `string` or
     *                     `foreignId`, or the type `addColumn()` passes
     * @param bool $nullable whether the column allows null
     * @param SourceLocation $location the line of the definition
     * @param SourceLocation|null $unread the first line after the definition that changes the
     *                                    table in a way Nexus could not read, which may have
     *                                    changed the column; null when there is none
     */
    public function __construct(
        public string $name,
        public string $type,
        public bool $nullable,
        public SourceLocation $location,
        public ?SourceLocation $unread = null,
    ) {}

    /**
     * The same column under its new name after `renameColumn()`, with the type, nullability,
     * line of its definition and mark of an unread change.
     */
    public function withName(string $name): self
    {
        return new self($name, $this->type, $this->nullable, $this->location, $this->unread);
    }

    /**
     * The same column, marked as one a change at the line may have altered, unless an
     * earlier change already did.
     */
    public function leftUnread(SourceLocation $location): self
    {
        return new self($this->name, $this->type, $this->nullable, $this->location, $this->unread ?? $location);
    }
}
