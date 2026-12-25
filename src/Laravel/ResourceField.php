<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * A field of the JSON an API resource gives: its name, the value the code gives it, whether
 * the resource may leave it out, and the line that gives it.
 */
final readonly class ResourceField
{
    /**
     * @param bool $optional whether the JSON may lack the field, as when `when()` gives it
     *                       without a default
     * @param SourceLocation $location the line that gives the field its value
     */
    public function __construct(
        public string $name,
        public FieldValue $value,
        public bool $optional,
        public SourceLocation $location,
    ) {}

    /**
     * The field, as in `title: string`, or `title?: string` for one the JSON may lack.
     */
    public function key(): string
    {
        return $this->name . ($this->optional ? '?' : '') . ": {$this->value->key()}";
    }

    /**
     * This field, which the JSON may lack.
     */
    public function asOptional(): self
    {
        return new self($this->name, $this->value, true, $this->location);
    }

    /**
     * This field or the other of the name, as two runs may give either, at the line of this
     * one.
     */
    public function either(self $other): self
    {
        return new self($this->name, UnionValue::of($this->value, $other->value), $this->optional || $other->optional, $this->location);
    }

    /**
     * This field, or the later one of the name where the JSON lacks this one, as `filter()`
     * keeps the first of the two that is there.
     */
    public function orElse(self $later): self
    {
        return $this->optional ? new self($this->name, UnionValue::of($this->value, $later->value), $later->optional, $this->location) : $this;
    }
}
