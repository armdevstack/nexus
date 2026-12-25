<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Confidence;
use Nexus\Graph\SourceLocation;

/**
 * The table Eloquent maps a model to, as far as the source tells: its name, how sure Nexus is
 * of it, and the line that decides it, such as the model's `$table` or `#[Table]`.
 */
final readonly class TableMapping
{
    /**
     * @param SourceLocation|null $evidence the line that decides the table
     * @param Doubt|null $doubt why the table may be another; null when the source settles it
     */
    public function __construct(
        public string $table,
        public Confidence $confidence,
        public ?SourceLocation $evidence,
        public ?Doubt $doubt = null,
    ) {}
}
