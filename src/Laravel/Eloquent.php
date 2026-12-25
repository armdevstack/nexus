<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Confidence;
use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassAttribute;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\PropertyInfo;

/**
 * What Eloquent decides about a model class at runtime, read from the project's source:
 * whether a class is a model, its table, its key and its foreign key name.
 */
final readonly class Eloquent
{
    private const array MODEL_BASES = [
        'illuminate\database\eloquent\model',
        'illuminate\foundation\auth\user',
    ];

    private const string TABLE_ATTRIBUTE = 'Illuminate\Database\Eloquent\Attributes\Table';

    private const string CONNECTION_ATTRIBUTE = 'Illuminate\Database\Eloquent\Attributes\Connection';

    /**
     * Traits whose getKeyType() makes a key they generate a string.
     */
    private const array STRING_KEY_TRAITS = [
        'illuminate\database\eloquent\concerns\hasuuids',
        'illuminate\database\eloquent\concerns\hasversion4uuids',
        'illuminate\database\eloquent\concerns\hasulids',
    ];

    private const string ULID_TRAIT = 'illuminate\database\eloquent\concerns\hasulids';

    private const array PIVOT_BASES = [
        'illuminate\database\eloquent\relations\pivot',
        'illuminate\database\eloquent\relations\morphpivot',
    ];

    /**
     * @param Naming $naming the names Laravel derives from the class: the table, when the
     *                       model declares none, and the foreign key
     */
    public function __construct(
        private Naming $naming,
    ) {}

    /**
     * Whether the class is a concrete Eloquent model: it extends Model, Foundation\Auth\User,
     * Pivot or MorphPivot, directly or through parents of the project. An abstract base model
     * is not one.
     */
    public function isModel(ClassIndex $classes, ClassInfo $class): bool
    {
        return ! $class->isAbstract && $this->extendsAny($classes, $class->name, [...self::MODEL_BASES, ...self::PIVOT_BASES]);
    }

    /**
     * Whether the model extends Pivot or MorphPivot, directly or through parents of the
     * project, so that Laravel names its table in the singular.
     */
    public function isPivot(ClassIndex $classes, string $model): bool
    {
        return $this->extendsAny($classes, $model, self::PIVOT_BASES);
    }

    /**
     * Model::getTable(): the $table the model, one of its traits or a parent declares, or the
     * name of a #[Table] attribute as Laravel weighs the two, else the naming rule. A
     * getTable() of the project, which may return anything, and a name the source does not
     * spell out leave the table in doubt.
     */
    public function table(ClassIndex $classes, string $model): TableMapping
    {
        $mapping = $this->declaredTable($classes, $model);
        $override = $this->methodLocation($classes, $model, 'getTable');

        if ($override === null) {
            return $mapping;
        }

        return new TableMapping(
            $mapping->table,
            Confidence::Inferred,
            $override,
            new Doubt("Model {$model} overrides getTable(), which Nexus does not run; it assumes the table {$mapping->table}.", $override),
        );
    }

    /**
     * Model::initializeModelAttributes(): a #[Table] on the model itself wins over a $table it
     * inherits; a $table with a value wins over any other #[Table].
     */
    private function declaredTable(ClassIndex $classes, string $model): TableMapping
    {
        $declaration = $this->declaration($classes, $model, 'table');
        $attribute = $this->classAttribute($classes, $model, self::TABLE_ATTRIBUTE);
        $derived = new TableMapping(
            $this->naming->tableForModel($model, $this->isPivot($classes, $model)),
            Confidence::Inferred,
            $classes->find($model)?->location,
        );

        if ($attribute !== null && $attribute[2] && ! ($declaration[2] ?? false)) {
            return $this->attributeTable($model, $attribute[0], $attribute[1], $derived);
        }

        if ($declaration !== null && $declaration[0]->hasDefault) {
            return $this->propertyTable($model, $declaration[0], $declaration[1], $derived);
        }

        return $attribute === null ? $derived : $this->attributeTable($model, $attribute[0], $attribute[1], $derived);
    }

    private function propertyTable(string $model, PropertyInfo $property, SourceLocation $location, TableMapping $derived): TableMapping
    {
        if ($property->defaultString === null) {
            return new TableMapping(
                $derived->table,
                Confidence::Inferred,
                $location,
                new Doubt("Model {$model} sets \$table to a value that cannot be read from the source; Nexus assumes the table {$derived->table}, the name Laravel derives from the class.", $location),
            );
        }

        return new TableMapping($property->defaultString, Confidence::Certain, $location);
    }

    private function attributeTable(string $model, ClassAttribute $attribute, SourceLocation $location, TableMapping $derived): TableMapping
    {
        $name = $attribute->argument(0, 'name');

        if ($name === null || Ast::isNull($name)) {
            return $derived;
        }

        $table = Ast::string($name);

        if ($table === null) {
            return new TableMapping(
                $derived->table,
                Confidence::Inferred,
                $location,
                new Doubt("Model {$model} takes its table from a #[Table] attribute whose name cannot be read from the source; Nexus assumes the table {$derived->table}, the name Laravel derives from the class.", $location),
            );
        }

        return new TableMapping($table, Confidence::Certain, $location);
    }

    /**
     * Model::getKeyName(): the $primaryKey the model, one of its traits or a parent declares,
     * else the key of a #[Table] attribute, else "id".
     */
    public function keyName(ClassIndex $classes, string $model): string
    {
        $key = $this->declaration($classes, $model, 'primaryKey')[0]->defaultString ?? 'id';
        $attribute = $key === 'id' ? $this->classAttribute($classes, $model, self::TABLE_ATTRIBUTE) : null;

        // `key: false`, a model without a key, keeps "id": no foreign key can point at it.
        return $attribute === null ? $key : Ast::string($attribute[0]->argument(1, 'key')) ?? $key;
    }

    /**
     * Why Model::getKeyName() may give another name than keyName() reads: a getKeyName() of the
     * project, which Nexus does not run, a `$primaryKey` whose value the source does not tell,
     * or a #[Table] that gives the model no key or a key the source does not tell; null when it
     * gives that name.
     */
    public function keyNameDoubt(ClassIndex $classes, string $model): ?Doubt
    {
        $method = $classes->composedMethod($model, 'getKeyName');
        $declaration = $this->declaration($classes, $model, 'primaryKey');
        $attribute = ($declaration[0]->defaultString ?? 'id') === 'id' ? $this->classAttribute($classes, $model, self::TABLE_ATTRIBUTE) : null;
        $key = $attribute === null ? null : $attribute[0]->argument(1, 'key');

        return match (true) {
            $method !== null => new Doubt("{$method->part->name}::{$method->name}() gives {$model} its key, which Nexus does not run.", $method->location()),
            $declaration !== null && $declaration[0]->defaultString === null => new Doubt("Nexus cannot tell the \$primaryKey of {$model}: the source does not spell out its value as a string.", $declaration[1]),
            $attribute !== null && $key !== null && ! Ast::isNull($key) && Ast::string($key) === null => new Doubt(
                Ast::bool($key) === false ? "{$model} has no key: its #[Table] gives it none." : "Nexus cannot tell the key the #[Table] of {$model} gives it: the source does not spell it out as a string.",
                $attribute[1],
            ),
            default => null,
        };
    }

    /**
     * Model::getKeyType(): the $keyType the model declares, else the keyType of a #[Table]
     * attribute, else "int"; "string" for a key that HasUuids or HasUlids generates, unless
     * the model's own uniqueIds(), which Nexus does not run, picks the columns.
     */
    public function keyType(ClassIndex $classes, string $model): string
    {
        if ($this->usesUniqueIds($classes, $model) && $this->methodLocation($classes, $model, 'uniqueIds') === null) {
            return 'string';
        }

        $type = $this->declaration($classes, $model, 'keyType')[0]->defaultString ?? 'int';
        $attribute = $type === 'int' ? $this->classAttribute($classes, $model, self::TABLE_ATTRIBUTE) : null;

        return $attribute === null ? $type : Ast::string($attribute[0]->argument(2, 'keyType')) ?? $type;
    }

    /**
     * Whether the model uses HasUuids, HasVersion4Uuids or HasUlids, which generate the columns
     * uniqueIds() names, the key by default, and neither increment nor cast them.
     */
    public function usesUniqueIds(ClassIndex $classes, string $model): bool
    {
        return $this->usesAny($classes, $model, self::STRING_KEY_TRAITS);
    }

    /**
     * Whether the model generates its keys as ULIDs, through HasUlids.
     */
    public function hasUlids(ClassIndex $classes, string $model): bool
    {
        return $this->usesAny($classes, $model, [self::ULID_TRAIT]);
    }

    /**
     * Model::getConnectionName(), as initializeModelAttributes() leaves `$connection`: the
     * #[Connection] on the model's own declaration, unless the model declares the property
     * itself, else the `$connection` the model, one of its traits or a parent declares, else
     * the nearest #[Connection]; the default connection when there is none. A name the source
     * does not spell out, and a getConnectionName() of the project, are a doubt.
     */
    public function connection(ClassIndex $classes, string $model): ModelConnection
    {
        $method = $this->methodLocation($classes, $model, 'getConnectionName');
        $property = $this->declaration($classes, $model, 'connection');
        $attribute = $this->classAttribute($classes, $model, self::CONNECTION_ATTRIBUTE);
        $overrides = $attribute !== null && $attribute[2] && ! ($property[2] ?? false);

        return match (true) {
            $method !== null => new ModelConnection(doubt: new Doubt("The getConnectionName() of {$model}, which Nexus does not run, names its connection.", $method)),
            $property !== null && $property[0]->hasDefault && ! $overrides => self::propertyConnection($model, $property[0], $property[1]),
            $attribute !== null => self::attributeConnection($model, $attribute[0], $attribute[1]),
            default => new ModelConnection(),
        };
    }

    private static function propertyConnection(string $model, PropertyInfo $property, SourceLocation $location): ModelConnection
    {
        return $property->defaultString === null
            ? new ModelConnection(doubt: new Doubt("Model {$model} sets \$connection to a value that cannot be read from the source.", $location))
            : new ModelConnection($property->defaultString);
    }

    private static function attributeConnection(string $model, ClassAttribute $attribute, SourceLocation $location): ModelConnection
    {
        $name = Ast::string($attribute->argument(0, 'name'));

        return $name === null
            ? new ModelConnection(doubt: new Doubt("Model {$model} takes its connection from a #[Connection] attribute whose name cannot be read from the source.", $location))
            : new ModelConnection($name);
    }

    /**
     * Model::getForeignKey(): the column other tables use to point at the model.
     */
    public function foreignKey(ClassIndex $classes, string $model): string
    {
        return $this->naming->foreignKeyForModel($model, $this->keyName($classes, $model));
    }

    /**
     * @return array{PropertyInfo, SourceLocation, bool}|null the declaration of the property
     *                                                        the model has: its own, from one
     *                                                        of its traits, or the nearest
     *                                                        parent's; and whether the model
     *                                                        declares it itself, in its body
     *                                                        or a trait
     */
    private function declaration(ClassIndex $classes, string $model, string $property): ?array
    {
        foreach ($classes->lineage($model) as $depth => $class) {
            foreach ($classes->composition($class) as $part) {
                $declaration = $part->property($property);

                if ($declaration !== null) {
                    return [$declaration, new SourceLocation($part->location->file, $declaration->line), $depth === 0 && $class->name === $model];
                }
            }
        }

        return null;
    }

    /**
     * Model::resolveClassAttribute(): the attribute of the class on the model, else on a trait
     * it uses itself, else the same for each parent in turn.
     *
     * @param string $name the attribute class, such as #[Table]
     *
     * @return array{ClassAttribute, SourceLocation, bool}|null the attribute, where it is, and
     *                                                          whether it is on the model's
     *                                                          own declaration
     */
    private function classAttribute(ClassIndex $classes, string $model, string $name): ?array
    {
        foreach ($classes->lineage($model) as $depth => $class) {
            $traits = array_filter(array_map($classes->trait(...), $class->traits));

            foreach ([$class, ...$traits] as $part) {
                $attribute = $part->attribute($name);

                if ($attribute !== null) {
                    return [$attribute, new SourceLocation($part->location->file, $attribute->line), $depth === 0 && $part === $class];
                }
            }
        }

        return null;
    }

    /**
     * class_uses_recursive(): whether the model, a parent or a trait of the project they use
     * uses one of the traits.
     *
     * @param list<string> $traits lowercase trait names
     */
    private function usesAny(ClassIndex $classes, string $model, array $traits): bool
    {
        foreach ($classes->lineage($model) as $class) {
            foreach ($classes->composition($class) as $part) {
                if (array_intersect(array_map(strtolower(...), $part->traits), $traits) !== []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Where the method the model runs is declared in the project: in the model, one of its
     * traits, or the nearest parent.
     */
    private function methodLocation(ClassIndex $classes, string $model, string $method): ?SourceLocation
    {
        return $classes->declaringPart($model, $method)?->methodLocation($method);
    }

    /**
     * @param list<string> $bases lowercase class names
     */
    private function extendsAny(ClassIndex $classes, string $class, array $bases): bool
    {
        $ancestors = array_map(strtolower(...), $classes->ancestors($class));

        return array_intersect($ancestors, $bases) !== [];
    }
}
