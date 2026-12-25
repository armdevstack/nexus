<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration\Schema;

use Nexus\Graph\SourceLocation;

/**
 * A column name the table no longer has, because a migration dropped the column or renamed it
 * to another name, and no later one added it back.
 */
final readonly class DroppedColumn
{
    /**
     * @param string|null $renamedTo the name `renameColumn()` gave the column, or null when it
     *                               was dropped
     * @param SourceLocation $location the line that dropped or renamed it
     * @param SourceLocation|null $unread the first line after it went that changes the table
     *                                    in a way Nexus could not read, which may have added
     *                                    it back; null when there is none
     */
    public function __construct(
        public string $name,
        public ?string $renamedTo,
        public SourceLocation $location,
        public ?SourceLocation $unread = null,
    ) {}

    /**
     * The same dropped column, marked as one a change at the line may have added back, unless
     * an earlier change already did.
     */
    public function leftUnread(SourceLocation $location): self
    {
        return new self($this->name, $this->renamedTo, $this->location, $this->unread ?? $location);
    }
}
