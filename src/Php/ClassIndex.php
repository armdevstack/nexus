<?php

declare(strict_types=1);

namespace Nexus\Php;

use Closure;

/**
 * The classes, traits, interfaces and enums the project declares, found by name as PHP finds
 * them, without regard to case or a leading backslash, with the concrete classes behind each
 * interface and each parent class.
 */
final readonly class ClassIndex
{
    /**
     * @var array<string, ClassInfo>
     */
    private array $classes;

    /**
     * @var array<string, ClassInfo>
     */
    private array $traits;

    /**
     * @var array<string, ClassInfo>
     */
    private array $interfaces;

    /**
     * @var array<string, ClassInfo>
     */
    private array $enums;

    /**
     * @var array<string, list<ClassInfo>> interface => the concrete classes that implement it
     */
    private array $implementations;

    /**
     * @var array<string, list<ClassInfo>> class => the concrete project classes that extend it
     */
    private array $concreteSubclasses;

    /**
     * @param list<ClassInfo> $classes the classes, traits, interfaces and enums of the project
     */
    public function __construct(array $classes = [])
    {
        $indexed = [];
        $traits = [];
        $interfaces = [];
        $enums = [];

        foreach ($classes as $class) {
            if ($class->isTrait) {
                $traits[self::key($class->name)] = $class;
            } elseif ($class->isInterface) {
                $interfaces[self::key($class->name)] = $class;
            } elseif ($class->isEnum) {
                $enums[self::key($class->name)] = $class;
            } else {
                $indexed[self::key($class->name)] = $class;
            }
        }

        ksort($indexed, SORT_STRING);
        $this->classes = $indexed;
        $this->traits = $traits;
        $this->interfaces = $interfaces;
        $this->enums = $enums;
        $this->implementations = $this->implementationsByInterface();
        $this->concreteSubclasses = $this->concreteSubclassesByAncestor();
    }

    /**
     * @return ClassInfo|null the project class with the name; null for a trait, an interface,
     *                        an enum or a class the project does not declare
     */
    public function find(string $name): ?ClassInfo
    {
        return $this->classes[self::key($name)] ?? null;
    }

    /**
     * @return ClassInfo|null the class, trait, interface or enum the project declares under the
     *                        name, which PHP keeps in one namespace for all four; null for a
     *                        name the project does not declare
     */
    public function declaration(string $name): ?ClassInfo
    {
        $key = self::key($name);

        return $this->classes[$key] ?? $this->traits[$key] ?? $this->interfaces[$key] ?? $this->enums[$key] ?? null;
    }

    /**
     * Whether the project declares an enum with the name.
     */
    public function isEnum(string $name): bool
    {
        return isset($this->enums[self::key($name)]);
    }

    /**
     * @return string|null the type of the values the enum of the project gives its cases, `int`
     *                     or `string`; null for a pure enum, and for a name that is no enum of
     *                     the project
     */
    public function enumBacking(string $name): ?string
    {
        return ($this->enums[self::key($name)] ?? null)?->backing;
    }

    /**
     * Whether the enum of the project implements the interface, itself or through interfaces
     * of the project that extend it. An interface declared outside the project is not read.
     */
    public function enumImplements(string $enum, string $interface): bool
    {
        return $this->isEnum($enum) && in_array(self::key($interface), array_map(self::key(...), $this->implemented($enum)), true);
    }

    /**
     * @return list<string> every interface the class or enum implements, or the interface
     *                      extends, fully qualified: those it and its project parents declare,
     *                      and those the project interfaces among them extend, at any depth;
     *                      an interface declared outside the project is not read
     */
    public function implemented(string $name): array
    {
        $interface = $this->interfaces[self::key($name)] ?? null;
        $pending = $interface !== null ? $interface->interfaces : array_merge(...array_map(static fn(ClassInfo $class): array => $class->interfaces, $this->lineage($name)));
        $implemented = [];

        while ($pending !== []) {
            $interface = array_shift($pending);

            if (! isset($implemented[self::key($interface)])) {
                $implemented[self::key($interface)] = $this->interfaces[self::key($interface)]->name ?? ltrim($interface, '\\');
                array_push($pending, ...$this->interfaces[self::key($interface)]->interfaces ?? []);
            }
        }

        return array_values($implemented);
    }

    /**
     * @return ClassInfo|null the project trait with the name; null for a class or a trait the
     *                        project does not declare
     */
    public function trait(string $name): ?ClassInfo
    {
        return $this->traits[self::key($name)] ?? null;
    }

    /**
     * Where PHP takes the members a class declares itself: its own body, then each trait of
     * the project it uses, and the traits those use, each once.
     *
     * @return list<ClassInfo>
     */
    public function composition(ClassInfo $class): array
    {
        $parts = [self::key($class->name) => $class];
        $pending = $class->traits;

        while ($pending !== []) {
            $trait = $this->trait(array_shift($pending));

            if ($trait !== null && ! isset($parts[self::key($trait->name)])) {
                $parts[self::key($trait->name)] = $trait;
                array_push($pending, ...$trait->traits);
            }
        }

        return array_values($parts);
    }

    /**
     * @return list<ClassInfo> the classes of the project, traits, interfaces and enums left
     *                         out, sorted by lowercase name
     */
    public function all(): array
    {
        return array_values($this->classes);
    }

    /**
     * @return list<ClassInfo> the enums of the project, sorted by lowercase name
     */
    public function enums(): array
    {
        $enums = $this->enums;
        ksort($enums, SORT_STRING);

        return array_values($enums);
    }

    /**
     * @return list<ClassInfo> the interfaces of the project, sorted by lowercase name
     */
    public function interfaces(): array
    {
        $interfaces = $this->interfaces;
        ksort($interfaces, SORT_STRING);

        return array_values($interfaces);
    }

    /**
     * @return list<ClassInfo> the traits of the project, sorted by lowercase name
     */
    public function traits(): array
    {
        $traits = $this->traits;
        ksort($traits, SORT_STRING);

        return array_values($traits);
    }

    /**
     * @return list<string> parent first, ending with the first ancestor outside the project
     */
    public function ancestors(string $name): array
    {
        $ancestors = [];
        $seen = [];
        $current = $this->find($name);

        while ($current?->parent !== null && ! isset($seen[self::key($current->parent)])) {
            $seen[self::key($current->parent)] = true;
            $ancestors[] = $current->parent;
            $current = $this->find($current->parent);
        }

        return $ancestors;
    }

    /**
     * The class of the lineage whose own body or traits hold the part: the one `self` and
     * `parent` name in the part's code, as PHP binds them in a trait to the class that uses
     * it; the part itself when no class of the lineage holds it.
     */
    public function owningClass(string $class, ClassInfo $part): ClassInfo
    {
        $key = self::key($part->name);
        $holds = fn(ClassInfo $candidate): bool => array_any($this->composition($candidate), static fn(ClassInfo $held): bool => self::key($held->name) === $key);

        return array_find($this->lineage($class), $holds) ?? $part;
    }

    /**
     * Every part of the project whose declarations the class has, in the order PHP looks a
     * member up: the composition of the class, then that of each parent in turn.
     *
     * @return list<ClassInfo>
     */
    public function parts(string $class): array
    {
        return array_merge(...array_map($this->composition(...), $this->lineage($class)));
    }

    /**
     * @return list<string> what the class takes members from outside the project, as written:
     *                      each trait its parts use that the project does not declare, then
     *                      the first ancestor outside the project; none for a class whose
     *                      members are all in the project, or that it does not declare
     */
    public function outsideParts(string $class): array
    {
        $traits = array_merge(...array_map(static fn(ClassInfo $part): array => $part->traits, $this->parts($class)));
        $outside = array_filter($traits, fn(string $trait): bool => $this->trait($trait) === null);
        $ancestors = $this->ancestors($class);
        $parent = $ancestors === [] ? null : $ancestors[array_key_last($ancestors)];

        return array_values(array_unique($parent === null || $this->find($parent) !== null ? $outside : [...$outside, $parent]));
    }

    /**
     * @return list<ClassInfo> the class and the ancestors that live in the project, nearest
     *                         first; an enum, which has no parent, alone
     */
    public function lineage(string $name): array
    {
        $enum = $this->enums[self::key($name)] ?? null;

        if ($enum !== null) {
            return [$enum];
        }

        $classes = array_map($this->find(...), [$name, ...$this->ancestors($name)]);

        return array_values(array_filter($classes, static fn(?ClassInfo $class): bool => $class !== null));
    }

    /**
     * Every declaration of the project whose members the class or enum has: its parts, as
     * {@see parts()} lists them, then the project interfaces it implements. For an interface,
     * the interface and the project interfaces it extends.
     *
     * @return list<ClassInfo>
     */
    public function declarationsOf(string $name): array
    {
        $interface = $this->interfaces[self::key($name)] ?? null;
        $interfaces = array_map(fn(string $implemented): ?ClassInfo => $this->interfaces[self::key($implemented)] ?? null, $this->implemented($name));

        return [
            ...($interface !== null ? [$interface] : $this->parts($name)),
            ...array_filter($interfaces, static fn(?ClassInfo $declaration): bool => $declaration !== null),
        ];
    }

    /**
     * @return list<ClassInfo> the classes and enums of the project that have the members of the
     *                         declaration, as {@see declarationsOf()} finds them: the
     *                         subclasses of a class, the classes and enums that use a trait,
     *                         and those that implement an interface, at any depth; sorted by
     *                         lowercase name
     */
    public function inheritors(string $name): array
    {
        $key = self::key($name);
        $inheritors = [];

        foreach ([...$this->classes, ...$this->enums] as $candidate => $class) {
            if ($candidate !== $key && array_any($this->declarationsOf($class->name), static fn(ClassInfo $declaration): bool => self::key($declaration->name) === $key)) {
                $inheritors[$candidate] = $class;
            }
        }

        ksort($inheritors, SORT_STRING);

        return array_values($inheritors);
    }

    /**
     * The nearest class of the project lineage that declares the method, so an inherited
     * controller action points at the code that runs.
     */
    public function methodOwner(string $class, string $method): ?ClassInfo
    {
        return array_find($this->lineage($class), static fn(ClassInfo $info): bool => $info->methodLocation($method) !== null);
    }

    /**
     * The class or trait of the project whose declaration PHP runs when the method, named
     * without regard to case, is called on the class, as {@see composedMethod()} finds it.
     * Unlike {@see methodOwner()}, it looks into traits, as `method_exists()` does. Where trait
     * adaptations decide it, {@see adaptingPart()} says so.
     */
    public function declaringPart(string $class, string $method): ?ClassInfo
    {
        return $this->composedMethod($class, $method)?->part;
    }

    /**
     * The declaration PHP runs when the method, named without regard to case, is called on the
     * class: at each level of the lineage, the class's own method, then the one its trait
     * adaptations pick or rename, then the first of its traits that gives one, each trait
     * composed the same way from its own body and the traits it uses. A declaration without a
     * body runs nothing and is passed over; a method only a trait outside the project gives is
     * not found.
     *
     * @param int $from the level of the lineage to start at: 0 for the class itself, 1 for its
     *                  parent, as `parent::` starts
     */
    public function composedMethod(string $class, string $method, int $from = 0): ?ComposedMethod
    {
        foreach (array_slice($this->lineage($class), $from, preserve_keys: true) as $depth => $info) {
            $found = $this->given($info, $method, []);

            if ($found !== null) {
                return new ComposedMethod($found[0], $found[1], $depth);
            }
        }

        return null;
    }

    /**
     * @param list<string> $methods such as those the framework may run on an object
     *
     * @return list<string> those of the methods the class has, as {@see composedMethod()}
     *                      finds them, in order
     */
    public function availableMethods(string $class, array $methods): array
    {
        return array_values(array_filter($methods, fn(string $method): bool => $this->composedMethod($class, $method) !== null));
    }

    /**
     * @return list<string> the methods of the project a call on `$this` in the class may run,
     *                      as {@see composedMethod()} finds them: its own and those it takes
     *                      from its traits, whatever their visibility, and those of its parents
     *                      that are not private to them; each once under the name it is called
     *                      by, in the order of the parts, a declaration without a body left out
     */
    public function methodsOf(string $class): array
    {
        return $this->methodsWhere($class, static fn(ComposedMethod $composed, Visibility $visibility): bool => $composed->depth === 0 || $visibility !== Visibility::Private);
    }

    /**
     * @return list<string> the public methods of the class, as {@see methodsOf()} lists them
     */
    public function publicMethods(string $class): array
    {
        return $this->methodsWhere($class, static fn(ComposedMethod $composed, Visibility $visibility): bool => $visibility === Visibility::Public);
    }

    /**
     * @return list<string> the public methods of the class that are not static, those code
     *                      outside it calls on an object of the class, as {@see methodsOf()}
     *                      lists them
     */
    public function objectMethods(string $class): array
    {
        return $this->methodsWhere($class, static fn(ComposedMethod $composed, Visibility $visibility): bool => $visibility === Visibility::Public
            && ! in_array(strtolower($composed->name), $composed->part->staticMethods, true));
    }

    /**
     * Whether PHP runs the method the class or trait declares when a method is called on the
     * class, under its own name or a name an `as` gives it, all named without regard to case.
     */
    public function runsMethod(string $class, string $declaration, string $method): bool
    {
        $names = [$method];

        foreach ($this->parts($class) as $part) {
            foreach ($part->adaptations as $name => [, $adapted]) {
                if (strcasecmp($adapted, $method) === 0) {
                    $names[] = $name;
                }
            }
        }

        return array_any($names, function (string $name) use ($class, $declaration, $method): bool {
            $composed = $this->composedMethod($class, $name);

            return $composed !== null
                && self::key($composed->part->name) === self::key($declaration)
                && strcasecmp($composed->name, $method) === 0;
        });
    }

    /**
     * The class or trait whose trait adaptations decide which declaration PHP runs for the
     * method, at the first class of the lineage whose traits give it: an `insteadof` picks one
     * of them, or an `as` gives one the name. Null when the method comes from a class's own
     * body or from traits no adaptation names it in, as {@see declaringPart()} finds it.
     */
    public function adaptingPart(string $class, string $method): ?ClassInfo
    {
        foreach ($this->lineage($class) as $info) {
            if ($info->implementsMethod($method)) {
                return null;
            }

            $parts = $this->composition($info);
            $adapting = array_find($parts, static fn(ClassInfo $part): bool => $part->adapts($method));

            if ($adapting !== null || array_any($parts, static fn(ClassInfo $part): bool => $part->implementsMethod($method))) {
                return $adapting;
            }
        }

        return null;
    }

    /**
     * @return list<ClassInfo> the concrete project classes and the enums that implement the
     *                         interface, themselves or through a project parent, or through a
     *                         project interface that extends it, by lowercase name
     */
    public function implementations(string $interface): array
    {
        return $this->implementations[self::key($interface)] ?? [];
    }

    /**
     * @return list<ClassInfo> the concrete project classes that extend the class, at any depth
     */
    public function concreteSubclasses(string $class): array
    {
        return $this->concreteSubclasses[self::key($class)] ?? [];
    }

    /**
     * @return list<ClassInfo> the classes, traits, interfaces and enums declared in the file,
     *                         relative to the project, sorted by lowercase name
     */
    public function inFile(string $file): array
    {
        $declared = array_filter([...$this->classes, ...$this->traits, ...$this->interfaces, ...$this->enums], static fn(ClassInfo $class): bool => $class->location->file === $file);
        ksort($declared, SORT_STRING);

        return array_values($declared);
    }

    /**
     * How many classes the project declares, traits, interfaces and enums not counted.
     */
    public function count(): int
    {
        return count($this->classes);
    }

    /**
     * The declaration a class or trait gives the method: its own with a body, the one its
     * trait adaptations pick or rename, or else the one the first of its traits gives.
     *
     * @param array<string, true> $entered the traits being composed, by lowercase name, which a
     *                                     trait that uses itself does not enter again
     *
     * @return array{ClassInfo, string}|null the declaration and the method's name there
     */
    private function given(ClassInfo $part, string $method, array $entered): ?array
    {
        if ($part->implementsMethod($method)) {
            return [$part, $method];
        }

        $entered[self::key($part->name)] = true;
        $adaptation = $part->adaptations[strtolower($method)] ?? null;

        if ($adaptation === null) {
            return $this->givenByTraits($part->traits, $method, $entered);
        }

        [$trait, $adapted] = $adaptation;

        return $this->givenByTraits($trait === null ? $part->traits : [$trait], $adapted, $entered);
    }

    /**
     * @param list<string> $traits
     * @param array<string, true> $entered
     *
     * @return array{ClassInfo, string}|null the declaration the first project trait gives
     */
    private function givenByTraits(array $traits, string $method, array $entered): ?array
    {
        foreach ($traits as $name) {
            $trait = $this->trait($name);
            $found = $trait === null || isset($entered[self::key($trait->name)]) ? null : $this->given($trait, $method, $entered);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param Closure(ComposedMethod, Visibility): bool $keeps whether a method PHP runs for a
     *                                                    name, with its visibility, is listed
     *
     * @return list<string> the names the class runs a method of the project for, each once, in
     *                      the order of the parts, that the method kept
     */
    private function methodsWhere(string $class, Closure $keeps): array
    {
        $names = [];

        foreach ($this->parts($class) as $part) {
            foreach ([...array_keys($part->methods), ...array_keys($part->adaptations)] as $name) {
                $names[strtolower($name)] ??= $name;
            }
        }

        $kept = [];

        foreach ($names as $name) {
            $composed = $this->composedMethod($class, $name);

            if ($composed !== null && $keeps($composed, $this->visibility($class, $name, $composed))) {
                $kept[] = $name;
            }
        }

        return $kept;
    }

    /**
     * The visibility of the method PHP runs for the name: the one a trait adaptation of the
     * level of the lineage that takes the method gives the name, else the one it is declared
     * with. A class's own method is never adapted.
     */
    private function visibility(string $class, string $method, ComposedMethod $composed): Visibility
    {
        $taker = $this->lineage($class)[$composed->depth];
        $given = $composed->part->name === $taker->name ? null : $taker->givenVisibilities[strtolower($method)] ?? null;

        return $given ?? $composed->part->visibilities[strtolower($composed->name)] ?? Visibility::Public;
    }

    /**
     * @return array<string, list<ClassInfo>>
     */
    private function concreteSubclassesByAncestor(): array
    {
        $subclasses = [];

        foreach ($this->classes as $class) {
            if ($class->isAbstract) {
                continue;
            }

            foreach ($this->ancestors($class->name) as $ancestor) {
                $subclasses[self::key($ancestor)][] = $class;
            }
        }

        return $subclasses;
    }

    /**
     * @return array<string, list<ClassInfo>>
     */
    private function implementationsByInterface(): array
    {
        $implementations = [];
        $concrete = $this->classes + $this->enums;
        ksort($concrete, SORT_STRING);

        foreach ($concrete as $class) {
            if ($class->isAbstract) {
                continue;
            }

            foreach ($this->implemented($class->name) as $interface) {
                $implementations[self::key($interface)][] = $class;
            }
        }

        return $implementations;
    }

    private static function key(string $name): string
    {
        return strtolower(ltrim($name, '\\'));
    }
}
