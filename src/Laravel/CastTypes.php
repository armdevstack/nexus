<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;
use ReflectionClass;

/**
 * Tells what a cast does with an attribute, as HasAttributes decides it: whether Eloquent reads
 * NULL through it as null (castAttribute(): a primitive cast type, an enum and Laravel's own
 * cast classes give null), and whether reading or setting the attribute through it stays with
 * the attribute's own column. Eloquent's own casts do all three; a cast class of the project or
 * a package, and an enum that is Castable, decide in a get() and a set(), which Nexus does not
 * read.
 */
final readonly class CastTypes
{
    private const string CASTABLE = 'Illuminate\Contracts\Database\Eloquent\Castable';

    /**
     * The interfaces of a class a cast can name, in lowercase: Eloquent runs the get() and
     * set() of a cast class, and the castUsing() of a Castable.
     */
    private const array CAST_INTERFACES = [
        'illuminate\contracts\database\eloquent\castable',
        'illuminate\contracts\database\eloquent\castsattributes',
        'illuminate\contracts\database\eloquent\castsinboundattributes',
    ];

    /**
     * The aliases a Laravel application declares by default, Facade::defaultAliases(), whose
     * names are also cast types, in lowercase: class_exists('Date') finds the Date facade.
     */
    private const array ALIASES = ['date'];

    /**
     * HasAttributes::$primitiveCastTypes: castAttribute() gives null for null before casting
     * to one of these.
     */
    private const array PRIMITIVE = [
        'array',
        'bool',
        'boolean',
        'collection',
        'custom_datetime',
        'date',
        'datetime',
        'decimal',
        'double',
        'encrypted',
        'encrypted:array',
        'encrypted:collection',
        'encrypted:json',
        'encrypted:object',
        'float',
        'hashed',
        'immutable_date',
        'immutable_datetime',
        'immutable_custom_datetime',
        'int',
        'integer',
        'json',
        'json:unicode',
        'object',
        'real',
        'string',
        'timestamp',
    ];

    /**
     * Laravel's cast classes, in lowercase; the get() of each gives null for null, and the
     * set() of each writes the attribute's own name.
     */
    private const array LARAVEL_CLASSES = [
        'illuminate\database\eloquent\casts\asarrayobject',
        'illuminate\database\eloquent\casts\asbinary',
        'illuminate\database\eloquent\casts\ascollection',
        'illuminate\database\eloquent\casts\asencryptedarrayobject',
        'illuminate\database\eloquent\casts\asencryptedcollection',
        'illuminate\database\eloquent\casts\asenumarrayobject',
        'illuminate\database\eloquent\casts\asenumcollection',
        'illuminate\database\eloquent\casts\asfluent',
        'illuminate\database\eloquent\casts\ashtmlstring',
        'illuminate\database\eloquent\casts\asstringable',
        'illuminate\database\eloquent\casts\asuri',
        'illuminate\database\eloquent\casts\asvector',
    ];

    /**
     * Whether reading the attribute gives null where the column is NULL, as far as Nexus can
     * tell: false for a cast class whose get() Nexus does not read, and for a cast Eloquent
     * does not know, which throws when the attribute is read.
     *
     * @param string $cast as {@see ModelCasts} keeps it, such as `decimal:2` or a class
     */
    public function keepsNull(ClassIndex $classes, string $cast): bool
    {
        return $this->isEloquents($classes, $cast);
    }

    /**
     * Whether reading the attribute through the cast gives the value of the attribute's own
     * column, as far as Nexus can tell: Eloquent's own casts do, while the get() of a cast
     * class, or of the caster a Castable enum names, receives every attribute and may build
     * the value from other columns.
     *
     * @param string $cast as {@see ModelCasts} keeps it, such as `decimal:2` or a class
     */
    public function readsOwnAttribute(ClassIndex $classes, string $cast): bool
    {
        return $this->isEloquents($classes, $cast);
    }

    /**
     * Whether setting the attribute through the cast writes the value under the attribute's
     * own name, as far as Nexus can tell: Eloquent's own casts do, while the set() of a cast
     * class, or of the caster a Castable enum names, may write other attributes instead.
     *
     * @param string $cast as {@see ModelCasts} keeps it, such as `decimal:2` or a class
     */
    public function setsOwnAttribute(ClassIndex $classes, string $cast): bool
    {
        return $this->isEloquents($classes, $cast);
    }

    /**
     * Why Nexus cannot tell that Eloquent reads NULL through the cast as null, a sentence to
     * report; null when it reads it as null.
     *
     * @param string $cast as {@see ModelCasts} keeps it, such as `decimal:2` or a class
     */
    public function doubt(ClassIndex $classes, string $cast): ?string
    {
        if ($this->keepsNull($classes, $cast)) {
            return null;
        }

        $class = ltrim(explode(':', $cast, 2)[0], '\\');

        return match (true) {
            $classes->isEnum($class) => "The enum {$class} is Castable: the get() of the caster its castUsing() returns decides what NULL reads as.",
            $classes->find($class) !== null => "Nexus does not read the get() of the cast {$class}, which decides what NULL reads as.",
            $this->isClassOfPhp($class) => "{$class} is a class of PHP, not a cast class: Eloquent throws when it reads the attribute.",
            in_array(strtolower($class), self::ALIASES, true) => "{$class} is the facade Laravel aliases by default, not a cast class: Eloquent throws when it reads the attribute.",
            str_contains($class, '\\') => "{$class} is outside the project, which Nexus does not read: a cast class decides what NULL reads as in its get(), an enum reads it as null.",
            default => "Nexus does not know the cast {$cast}.",
        };
    }

    /**
     * Whether a cast can name the project class or enum, so that Eloquent runs its code when it
     * reads or writes the attribute: an enum, or a concrete class that implements a cast
     * interface, itself or through a project parent or interface.
     */
    public function isCastTarget(ClassIndex $classes, string $class): bool
    {
        if ($classes->isEnum($class)) {
            return true;
        }

        return $classes->find($class)?->isAbstract === false
            && array_any($classes->implemented($class), static fn(string $interface): bool => in_array(strtolower($interface), self::CAST_INTERFACES, true));
    }

    /**
     * Whether Eloquent handles the cast itself: a primitive cast type, an enum that is not
     * Castable, or one of Laravel's cast classes, whose get() gives null for null and whose
     * set() writes the attribute's own name.
     *
     * @param string $cast as {@see ModelCasts} keeps it, such as `decimal:2` or a class
     */
    public function isEloquents(ClassIndex $classes, string $cast): bool
    {
        return in_array($this->castType($classes, $cast), self::PRIMITIVE, true)
            || ($classes->isEnum($cast) && ! $classes->enumImplements($cast, self::CASTABLE))
            || in_array(strtolower(ltrim(explode(':', $cast, 2)[0], '\\')), self::LARAVEL_CLASSES, true);
    }

    /**
     * The cast type as HasAttributes::getCastType() names it: a date or decimal cast without
     * its format or precision, a class as it is written, anything else trimmed and in
     * lowercase. So `DateTime`, which names PHP's class, is not the cast type `datetime`.
     *
     * @param string $cast as {@see ModelCasts} keeps it, such as `decimal:2` or a class
     */
    public function castType(ClassIndex $classes, string $cast): string
    {
        return match (true) {
            str_starts_with($cast, 'date:'), str_starts_with($cast, 'datetime:') => 'custom_datetime',
            str_starts_with($cast, 'immutable_date:'), str_starts_with($cast, 'immutable_datetime:') => 'immutable_custom_datetime',
            str_starts_with($cast, 'decimal:') => 'decimal',
            $this->namesClass($classes, $cast) => $cast,
            default => strtolower(trim($cast)),
        };
    }

    /**
     * Whether class_exists() finds a class by the name in a Laravel application, as far as
     * Nexus knows: a class of PHP, a class or an enum of the project, or a default alias.
     */
    private function namesClass(ClassIndex $classes, string $cast): bool
    {
        return $this->isClassOfPhp($cast)
            || $classes->find($cast) !== null
            || $classes->isEnum($cast)
            || in_array(strtolower($cast), self::ALIASES, true);
    }

    private function isClassOfPhp(string $name): bool
    {
        return class_exists($name, false) && new ReflectionClass($name)->isInternal();
    }
}
