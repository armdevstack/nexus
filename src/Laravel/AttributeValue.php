<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Override;

/**
 * An attribute of the model the resource wraps, read as `$this->title`, whose JSON the
 * model's column, cast, accessor or relation of the name decides.
 */
final readonly class AttributeValue implements FieldValue
{
    /**
     * @param string $name the attribute, as the model names it
     */
    public function __construct(
        public string $name,
    ) {}

    /**
     * The attribute, as in `attribute title`.
     */
    #[Override]
    public function key(): string
    {
        return "attribute {$this->name}";
    }
}
