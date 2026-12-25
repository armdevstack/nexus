<?php

declare(strict_types=1);

namespace Nexus\Api;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Node;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\CastJson;
use Nexus\Laravel\CastTypes;
use Nexus\Laravel\ColumnJson;
use Nexus\Laravel\DatabaseDriver;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Laravel\UnknownValue;
use Nexus\Php\ClassIndex;

/**
 * Tells the JSON an attribute of a model gives from what its table stores, as
 * Model::getAttributeValue() reads it without an accessor: through the cast getCasts() gives
 * it, which may be the cast of the key or the datetime cast SoftDeletes adds, and any cast
 * mergeCasts() may add; else as a date, for a timestamp column; else as the driver gives
 * the column.
 */
final readonly class StoredJson
{
    /**
     * The cast SoftDeletes gives its column, unless the model casts it.
     */
    private const string SOFT_DELETE_CAST = 'datetime';

    /**
     * The casts Eloquent turns a stored value into a Carbon date with, lowercase and without
     * the format that may follow a colon.
     */
    private const array DATE_CASTS = ['date', 'datetime', 'immutable_date', 'immutable_datetime', 'custom_datetime', 'immutable_custom_datetime'];

    /**
     * @param CastJson $casts tells the JSON of a cast
     * @param CastTypes $types tells whether a cast keeps null
     * @param ColumnJson $columns tells the JSON of a column without a cast, by driver
     */
    public function __construct(
        private CastJson $casts,
        private CastTypes $types,
        private ColumnJson $columns,
    ) {}

    /**
     * The JSON of the attribute; null when the model neither casts it nor has a column of the
     * name, so that it is no attribute of the table.
     */
    public function of(ClassIndex $classes, ModelFacts $model, string $attribute): ?TypedValue
    {
        $doubt = $model->casts->doubtFor($attribute, $model->model);

        if ($doubt !== null) {
            return new TypedValue(new UnknownValue(), [$doubt]);
        }

        $column = $this->column($model, $attribute);
        [$cast, $castDoubt] = $this->cast($model, $attribute, $column !== null);
        $merged = $model->casts->merged[$attribute] ?? [];

        if ($cast === null && $merged === []) {
            return $column === null ? null : $this->uncast($model, $attribute, $column);
        }

        $nullable = $column === null || self::nullable($model, $attribute);
        $location = $model->casts->locations[$attribute] ?? $model->location;
        $values = array_map(fn(string $cast): TypedValue => $this->castValue($classes, $cast, $nullable, $location), [...($cast === null ? [] : [$cast]), ...$merged]);

        // Without a cast getCasts() gives, or one Nexus doubts, the attribute may be read uncast.
        if ($cast === null || $castDoubt !== null) {
            $values[] = $column === null ? new TypedValue(ScalarValue::Null) : $this->uncast($model, $attribute, $column);
        }

        return TypedValue::either(...$values)->withDoubts(...($castDoubt === null ? [] : [$castDoubt]));
    }

    /**
     * The object the attribute holds once Eloquent casts it: a date for a date cast, the
     * column of a soft delete and a timestamp column, a case for the cast to an enum of the
     * project; null for any other, and where Nexus doubts the cast, or the model may cast the
     * attribute in more than one way.
     */
    public function objectOf(ClassIndex $classes, ModelFacts $model, string $attribute): ?StoredObject
    {
        $column = $this->column($model, $attribute);
        [$cast, $castDoubt] = $this->cast($model, $attribute, $column !== null);

        if ($model->casts->doubtFor($attribute, $model->model) !== null || $castDoubt !== null || ($model->casts->merged[$attribute] ?? []) !== []) {
            return null;
        }

        $nullable = $column === null || self::nullable($model, $attribute);
        $timestamp = $column !== null && $model->timestamps->doubt === null && array_key_exists($attribute, $model->timestamps->columns());

        return match (true) {
            $cast === null => $timestamp ? StoredObject::date($nullable) : null,
            in_array(strtolower(explode(':', $cast, 2)[0]), self::DATE_CASTS, true) => StoredObject::date($nullable),
            $classes->isEnum($cast) => StoredObject::enum($cast, $classes->enumBacking($cast), $nullable),
            default => null,
        };
    }

    /**
     * @return TypedValue|null the JSON the column gives without a cast, or a value Nexus cannot
     *                         tell for a table it does not know; null when the table has no
     *                         column of the name
     */
    private function column(ModelFacts $model, string $attribute): ?TypedValue
    {
        $node = $model->table?->column($attribute);
        $unread = $node?->attributes['unread'] ?? null;
        $type = $node?->attributes['type'] ?? null;
        $driver = $model->database->driver;

        return match (true) {
            $model->table === null => new TypedValue(new UnknownValue(), [new Doubt("No migration creates the table of {$model->model}, so Nexus does not know its columns.", $model->location)]),
            $node === null => self::unknownColumn($model),
            is_string($unread) => new TypedValue(new UnknownValue(), [new Doubt("Nexus could not read every change the migrations make to {$node->label}, at {$unread} for one.", $node->location)]),
            $driver === null => new TypedValue(new UnknownValue(), [new Doubt($model->database->source, $model->location)]),
            ! is_string($type) => new TypedValue(new UnknownValue(), [new Doubt("Nexus does not know the type of {$node->label}.", $node->location)]),
            default => $this->columnValue($node, $type, $driver),
        };
    }

    /**
     * @param string $type the Blueprint method that defines the column
     */
    private function columnValue(Node $node, string $type, DatabaseDriver $driver): TypedValue
    {
        $value = $this->columns->of($type, $driver);

        return $value instanceof UnknownValue
            ? new TypedValue($value, [new Doubt("Nexus cannot tell the JSON {$driver->value} gives {$node->label}, a column of the type {$type}.", $node->location)])
            : new TypedValue(UnionValue::of($value, ...(($node->attributes['nullable'] ?? null) === true ? [ScalarValue::Null] : [])));
    }

    /**
     * @param bool $stored whether the table may have a column of the name, which
     *                     getAttribute() reads the key from
     *
     * @return array{string|null, Doubt|null} the cast getCasts() gives the attribute, its own
     *                                        or the one Eloquent adds, and why Nexus doubts
     *                                        that Eloquent adds it
     */
    private function cast(ModelFacts $model, string $attribute, bool $stored): array
    {
        $own = $model->casts->casts[$attribute] ?? null;

        return match (true) {
            $own !== null => [$own, null],
            $stored && $attribute === $model->keyName && $model->key->type !== null => [$model->key->type, $model->key->doubt],
            $attribute === $model->softDeletes->column => [self::SOFT_DELETE_CAST, $model->softDeletes->doubt],
            default => [null, null],
        };
    }

    /**
     * The JSON of the column without a cast: a date for a timestamp column, which
     * getAttributeValue() turns into a Carbon, else the JSON the driver gives the column.
     */
    private function uncast(ModelFacts $model, string $attribute, TypedValue $column): TypedValue
    {
        if (! array_key_exists($attribute, $model->timestamps->columns())) {
            return $column;
        }

        $date = new TypedValue(UnionValue::of(ScalarValue::String, ...(self::nullable($model, $attribute) ? [ScalarValue::Null] : [])));

        // With a doubt, the model may not use timestamps, and the column gives its own JSON.
        return $model->timestamps->doubt === null ? $date : TypedValue::either($date, $column)->withDoubts($model->timestamps->doubt);
    }

    /**
     * @param SourceLocation|null $location the entry that names the cast, else the model
     */
    private function castValue(ClassIndex $classes, string $cast, bool $nullable, ?SourceLocation $location): TypedValue
    {
        $value = $this->casts->of($classes, $cast);

        return $value instanceof UnknownValue
            ? new TypedValue($value, [new Doubt("Nexus cannot tell the JSON the cast {$cast} gives.", $location)])
            : new TypedValue(UnionValue::of($value, ...($nullable && $this->types->keepsNull($classes, $cast) ? [ScalarValue::Null] : [])));
    }

    /**
     * @return TypedValue|null a value Nexus cannot tell when the migrations may have added the
     *                         column in a way Nexus could not read; null when the table
     *                         surely has no such column
     */
    private static function unknownColumn(ModelFacts $model): ?TypedValue
    {
        $doubt = $model->table?->doubt($model->location);

        return $doubt === null ? null : new TypedValue(new UnknownValue(), [$doubt]);
    }

    /**
     * Whether the column may hold null: one that allows it, or one Nexus does not know.
     */
    private static function nullable(ModelFacts $model, string $attribute): bool
    {
        $node = $model->table?->column($attribute);

        return ! $node instanceof Node || ($node->attributes['nullable'] ?? null) !== false;
    }
}
