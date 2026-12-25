<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Graph\SourceLocation;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;

/**
 * Compares the contract of two commits: what changed in the JSON each resource gives, and
 * whether it breaks a client written against the contract before.
 */
final readonly class ContractComparer
{
    /**
     * Every change, by resource class, the changes of a resource in the order of its fields
     * before, then the fields it adds. An object and a list are compared field by field and
     * by their items, so that a change names the field it is in; other values as a whole, by
     * how they fit ({@see JsonFits}). A value whose JSON is the same is no change.
     *
     * @return list<ContractChange>
     */
    public function changes(ApiContract $before, ApiContract $after): array
    {
        $fits = new JsonFits($before, $after);
        $classes = array_unique([...array_keys($before->resources), ...array_keys($after->resources)]);
        sort($classes);

        return array_merge(...array_map(fn(string $class): array => match (true) {
            !isset($after->resources[$class]) => [new ContractChange($class, '', ContractChangeKind::ResourceRemoved, $before->resources[$class]->value->key(), null)],
            !isset($before->resources[$class]) => [new ContractChange($class, '', ContractChangeKind::ResourceAdded, null, $after->resources[$class]->value->key())],
            default => $this->value($fits, $class, '', $before->resources[$class]->value, $after->resources[$class]->value, null),
        }, $classes));
    }

    /**
     * @param SourceLocation|null $location where the code gives the value after
     *
     * @return list<ContractChange>
     */
    private function value(JsonFits $fits, string $resource, string $path, FieldValue $before, FieldValue $after, ?SourceLocation $location): array
    {
        return match (true) {
            $before->key() === $after->key() => [],
            $before instanceof ObjectValue && $after instanceof ObjectValue => $this->object($fits, $resource, $path, $before, $after),
            $before instanceof ListValue && $after instanceof ListValue => $this->value($fits, $resource, "{$path}[]", $before->items, $after->items, $location),
            default => [new ContractChange($resource, $path, match ($fits->fit($before, $after)) {
                JsonFit::Fits => ContractChangeKind::TypeNarrowed,
                JsonFit::Breaks => ContractChangeKind::TypeChanged,
                JsonFit::Untold => ContractChangeKind::Untold,
            }, $before->key(), $after->key(), $location)],
        };
    }

    /**
     * The fields before, each against the field of its name after, then the fields added.
     *
     * @return list<ContractChange>
     */
    private function object(JsonFits $fits, string $resource, string $path, ObjectValue $before, ObjectValue $after): array
    {
        $had = $before->names();
        $added = array_filter($after->fields, static fn(ResourceField $field): bool => !in_array($field->name, $had, true));

        return [
            ...array_merge(...array_map(
                fn(ResourceField $field): array => $this->field($fits, $resource, self::path($path, $field->name), $field, $after->field($field->name)),
                $before->fields,
            )),
            ...array_map(
                static fn(ResourceField $field): ContractChange => new ContractChange($resource, self::path($path, $field->name), ContractChangeKind::FieldAdded, null, $field->value->key(), $field->location),
                array_values($added),
            ),
        ];
    }

    /**
     * A field gone, a field the JSON always had that may now be missing, and the changes of
     * its value.
     *
     * @return list<ContractChange>
     */
    private function field(JsonFits $fits, string $resource, string $path, ResourceField $before, ?ResourceField $after): array
    {
        if ($after === null) {
            return [new ContractChange($resource, $path, $before->optional ? ContractChangeKind::OptionalFieldRemoved : ContractChangeKind::FieldRemoved, $before->value->key(), null, $before->location)];
        }

        return [
            ...($after->optional && !$before->optional ? [new ContractChange($resource, $path, ContractChangeKind::FieldOptional, $before->value->key(), $after->value->key(), $after->location)] : []),
            ...$this->value($fits, $resource, $path, $before->value, $after->value, $after->location),
        ];
    }

    /**
     * The path of a field inside the object at the path.
     */
    private static function path(string $path, string $name): string
    {
        return $path === '' ? $name : "{$path}.{$name}";
    }
}
