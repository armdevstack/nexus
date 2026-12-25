<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;

/**
 * The column a model that uses SoftDeletes keeps the time of deletion in, as far as the source
 * tells: every query of the model filters on it.
 */
final readonly class ModelSoftDeletes
{
    /**
     * @param string|null $column the column, `deleted_at` by default; null for a model that
     *                            does not use SoftDeletes
     * @param Doubt|null $doubt why Nexus cannot tell that this is the column; null when the
     *                         source settles it
     */
    public function __construct(
        public ?string $column = null,
        public ?Doubt $doubt = null,
    ) {}
}
