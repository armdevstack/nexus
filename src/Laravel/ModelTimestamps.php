<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;

/**
 * The timestamp columns Eloquent writes when it saves a model, as far as the source tells.
 */
final readonly class ModelTimestamps
{
    /**
     * @param string|null $createdAt the column an insert sets, `created_at` by default; null
     *                               when the model sets none
     * @param string|null $updatedAt the column an insert and an update set, `updated_at` by
     *                               default; null when the model sets none
     * @param Doubt|null $doubt why Nexus cannot tell whether the model sets these columns;
     *                         null when the source settles it
     */
    public function __construct(
        public ?string $createdAt = null,
        public ?string $updatedAt = null,
        public ?Doubt $doubt = null,
    ) {}

    /**
     * @return array<string, string> column => when Eloquent sets it: `insert`, or
     *                               `insert and update`
     */
    public function columns(): array
    {
        return [
            ...($this->createdAt === null ? [] : [$this->createdAt => 'insert']),
            ...($this->updatedAt === null ? [] : [$this->updatedAt => 'insert and update']),
        ];
    }
}
