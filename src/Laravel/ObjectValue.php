<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Override;

/**
 * A JSON object: the fields the code gives it, in the order the JSON has them, and why it may
 * have others where the source does not tell them all. Where it has no field, PHP writes the
 * empty array it is as `[]`.
 */
final readonly class ObjectValue implements FieldValue
{
    /**
     * @param list<ResourceField> $fields each name once
     * @param Doubt|null $doubt why the object may have fields Nexus cannot name; null when the
     *                         source names them all
     */
    public function __construct(
        public array $fields = [],
        public ?Doubt $doubt = null,
    ) {}

    /**
     * The fields, as in `{id: attribute id, title?: string}`, ending in `...` when the object
     * may have others.
     */
    #[Override]
    public function key(): string
    {
        $fields = array_map(static fn(ResourceField $field): string => $field->key(), $this->fields);

        return '{' . implode(', ', $this->doubt === null ? $fields : [...$fields, '...']) . '}';
    }

    /**
     * The field of the name; null when the object has none.
     */
    public function field(string $name): ?ResourceField
    {
        return array_find($this->fields, static fn(ResourceField $field): bool => $field->name === $name);
    }

    /**
     * These fields, then those of the later object, as `filter()` merges them: of two fields
     * of one name, the earlier one keeps its place, and the later one counts only where the
     * JSON lacks the earlier one. The first doubt is kept.
     */
    public function followedBy(self $later): self
    {
        $fields = $this->byName();

        foreach ($later->fields as $field) {
            $fields[$field->name] = isset($fields[$field->name]) ? $fields[$field->name]->orElse($field) : $field;
        }

        return new self(array_values($fields), $this->doubt ?? $later->doubt);
    }

    /**
     * This object or the other, as two runs may give either: a field only one of them has is
     * optional, and one both have may be either. The first doubt is kept.
     */
    public function either(self $other): self
    {
        $fields = [];

        foreach ($this->fields as $field) {
            $match = $other->field($field->name);
            $fields[$field->name] = $match === null ? $field->asOptional() : $field->either($match);
        }

        foreach ($other->fields as $field) {
            $fields[$field->name] ??= $field->asOptional();
        }

        return new self(array_values($fields), $this->doubt ?? $other->doubt);
    }

    /**
     * This object without the fields of the names.
     *
     * @param list<string> $names
     */
    public function without(array $names): self
    {
        return new self(array_values(array_filter($this->fields, static fn(ResourceField $field): bool => ! in_array($field->name, $names, true))), $this->doubt);
    }

    /**
     * @return list<string> the names of the fields, in order
     */
    public function names(): array
    {
        return array_map(static fn(ResourceField $field): string => $field->name, $this->fields);
    }

    /**
     * This object, with the doubt unless it has one already.
     */
    public function withDoubt(?Doubt $doubt): self
    {
        return new self($this->fields, $this->doubt ?? $doubt);
    }

    /**
     * @return array<string, ResourceField>
     */
    private function byName(): array
    {
        $fields = [];

        foreach ($this->fields as $field) {
            $fields[$field->name] = $field;
        }

        return $fields;
    }
}
