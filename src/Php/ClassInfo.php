<?php

declare(strict_types=1);

namespace Nexus\Php;

use Nexus\Graph\SourceLocation;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Enum_;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Trait_;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\Node\Stmt\TraitUseAdaptation\Alias;
use PhpParser\Node\Stmt\TraitUseAdaptation\Precedence;

/**
 * What the class index knows of a class, a trait, an interface or an enum of the project: its
 * name, parent, interfaces, traits and attributes, where it and each of its methods and
 * properties are declared, the visibility of its methods and of the names its trait adaptations
 * give, which of its methods are static, and the call on itself each method made of one return
 * statement returns the result of.
 * Like ReflectionClass, it tells the four apart by isTrait, isInterface and isEnum.
 */
final readonly class ClassInfo
{
    /**
     * @param LineSpan $lines the lines of the whole declaration, its doc comment included
     * @param array<string, LineSpan> $methods method name => the lines of its declaration, its doc comment included
     * @param array<string, PropertyInfo> $properties
     * @param list<string> $interfaces the interfaces the declaration itself names, fully
     *                                 qualified: those a class or an enum implements, or
     *                                 those an interface extends
     * @param list<string> $traits the traits the class itself uses, fully qualified, in order
     * @param list<ClassAttribute> $attributes the attributes declared on the class itself
     * @param bool $isTrait whether this is a trait, whose members PHP copies into the classes
     *                      that use it
     * @param bool $isInterface whether this is an interface, whose methods have no body
     * @param bool $isEnum whether this is an enum, whose cases are its only instances
     * @param string|null $backing the type of the values a backed enum gives its cases, `int`
     *                             or `string`; null for a pure enum and for anything else
     * @param list<string> $abstractMethods the methods it declares without a body
     * @param array<string, array{string|null, string}> $adaptations lowercase name => the
     *                                                               trait and its method that
     *                                                               the trait adaptations of
     *                                                               the class run under the
     *                                                               name: `A::m insteadof B`
     *                                                               runs A's m as m, and
     *                                                               `B::m as n` B's m as n; an
     *                                                               alias that leaves the trait
     *                                                               out takes the method from
     *                                                               whichever trait gives it
     * @param array<string, SelfCall> $returnedCalls lowercase method => the call on `$this`
     *                                               that starts the value the method returns,
     *                                               when its code is one return statement
     * @param array<string, Visibility> $visibilities lowercase method => the visibility it is
     *                                                 declared with, for each method it declares
     *                                                 private or protected
     * @param array<string, Visibility> $givenVisibilities lowercase name => the visibility a
     *                                                      trait adaptation gives the method the
     *                                                      class runs under the name, as
     *                                                      `Totals::total as protected subtotal`
     *                                                      does
     * @param list<string> $staticMethods the methods it declares static, lowercase
     */
    public function __construct(
        public string $name,
        public ?string $parent,
        public bool $isAbstract,
        public SourceLocation $location,
        public LineSpan $lines,
        public array $methods = [],
        public array $properties = [],
        public array $interfaces = [],
        public array $traits = [],
        public bool $isTrait = false,
        public array $attributes = [],
        public array $abstractMethods = [],
        public array $adaptations = [],
        public bool $isInterface = false,
        public bool $isEnum = false,
        public ?string $backing = null,
        public array $returnedCalls = [],
        public array $visibilities = [],
        public array $givenVisibilities = [],
        public array $staticMethods = [],
    ) {}

    /**
     * Reads a class, a trait, an interface or an enum from its declaration. Property defaults
     * and attribute arguments are resolved as far as its own constants tell.
     *
     * @param string $name fully qualified
     * @param string $file relative to the project root
     */
    public static function fromNode(ClassLike $class, string $name, string $file): self
    {
        $values = KnownValues::in($class);
        $methods = [];
        $abstract = [];
        $returned = [];
        $visibilities = [];
        $static = [];

        foreach ($class->getMethods() as $method) {
            $methods[$method->name->toString()] = LineSpan::of($method);
            $visibility = Visibility::of($method->flags) ?? Visibility::Public;

            if ($method->isStatic()) {
                $static[] = $method->name->toLowerString();
            }

            if ($visibility !== Visibility::Public) {
                $visibilities[$method->name->toLowerString()] = $visibility;
            }

            $call = self::returnedCall($method, $values);

            if ($call !== null) {
                $returned[$method->name->toLowerString()] = $call;
            }

            // An interface states its methods without a body and without the abstract keyword.
            if ($method->stmts === null) {
                $abstract[] = $method->name->toString();
            }
        }

        $properties = [];

        foreach ($class->getProperties() as $property) {
            foreach ($property->props as $item) {
                $default = $values->resolve($item->default);
                $properties[$item->name->toString()] = new PropertyInfo(
                    $item->name->toString(),
                    $item->getStartLine(),
                    $values->string($item->default),
                    $default !== null && ! Ast::isNull($default),
                );
            }
        }

        // A promoted constructor parameter declares a property too, with no default of its own.
        foreach ($class->getMethod('__construct')->params ?? [] as $parameter) {
            if ($parameter->isPromoted() && $parameter->var instanceof Variable && is_string($parameter->var->name)) {
                $properties[$parameter->var->name] ??= new PropertyInfo($parameter->var->name, $parameter->getStartLine());
            }
        }

        $traits = [];

        foreach ($class->getTraitUses() as $use) {
            foreach ($use->traits as $trait) {
                $traits[] = $trait->toString();
            }
        }

        return new self(
            name: $name,
            parent: $class instanceof Class_ ? $class->extends?->toString() : null,
            isAbstract: $class instanceof Class_ && $class->isAbstract(),
            location: new SourceLocation($file, $class->getStartLine()),
            lines: LineSpan::of($class),
            methods: $methods,
            properties: $properties,
            interfaces: self::interfaces($class),
            traits: $traits,
            isTrait: $class instanceof Trait_,
            attributes: self::attributes($class, $values),
            abstractMethods: $abstract,
            adaptations: self::adaptations($class),
            isInterface: $class instanceof Interface_,
            isEnum: $class instanceof Enum_,
            backing: $class instanceof Enum_ ? $class->scalarType?->toLowerString() : null,
            returnedCalls: $returned,
            visibilities: $visibilities,
            givenVisibilities: self::givenVisibilities($class),
            staticMethods: $static,
        );
    }

    /**
     * @return ClassAttribute|null the first attribute of the class with the name
     */
    public function attribute(string $name): ?ClassAttribute
    {
        return array_find($this->attributes, static fn(ClassAttribute $attribute): bool => strcasecmp($attribute->name, $name) === 0);
    }

    /**
     * Where the class itself declares the method, named without regard to case as PHP does:
     * the line its declaration starts on, below the doc comment. An inherited method is not
     * found here; {@see ClassIndex::methodOwner()} looks through the parents.
     */
    public function methodLocation(string $method): ?SourceLocation
    {
        $name = array_find_key(
            $this->methods,
            static fn(LineSpan $lines, string $name): bool => strcasecmp($name, $method) === 0,
        );

        return $name === null ? null : new SourceLocation($this->location->file, $this->methods[$name]->declaredAt);
    }

    /**
     * Whether the class itself uses the trait, named fully qualified, without regard to case.
     */
    public function usesTrait(string $trait): bool
    {
        return array_any($this->traits, static fn(string $used): bool => strcasecmp(ltrim($used, '\\'), ltrim($trait, '\\')) === 0);
    }

    /**
     * Whether the class itself declares the method with a body, named without regard to case.
     */
    public function implementsMethod(string $method): bool
    {
        return $this->methodLocation($method) !== null
            && ! array_any($this->abstractMethods, static fn(string $name): bool => strcasecmp($name, $method) === 0);
    }

    /**
     * Whether the trait adaptations of the class name the method, without regard to case: an
     * `insteadof` picks which trait's method it is, or an `as` gives a trait's method that
     * name. PHP then runs a method Nexus does not place by the order of the traits.
     */
    public function adapts(string $method): bool
    {
        return isset($this->adaptations[strtolower($method)]);
    }

    /**
     * @return string|null the method whose declaration or doc comment includes the line
     */
    public function methodAt(int $line): ?string
    {
        return array_find_key($this->methods, static fn(LineSpan $lines): bool => $lines->contains($line));
    }

    /**
     * @return PropertyInfo|null the property the class itself declares in its body, by its
     *                           exact name, as property names are case-sensitive; a property
     *                           promoted in the constructor is not one
     */
    public function property(string $name): ?PropertyInfo
    {
        return $this->properties[$name] ?? null;
    }

    /**
     * @return list<string> fully qualified
     */
    private static function interfaces(ClassLike $class): array
    {
        $names = match (true) {
            $class instanceof Class_, $class instanceof Enum_ => $class->implements,
            $class instanceof Interface_ => $class->extends,
            default => [],
        };

        return array_values(array_map(static fn(Name $interface): string => $interface->toString(), $names));
    }

    /**
     * @param KnownValues $values what is known in the class, which tells the strings the
     *                            arguments hold
     *
     * @return SelfCall|null the call on `$this` the one return statement of the method starts
     *                       its value with, before the calls made on its result, as
     *                       `$this->hasMany(Comment::class)` in
     *                       `return $this->hasMany(Comment::class)->latest();`; null for a
     *                       method with other code, or whose value starts otherwise
     */
    private static function returnedCall(ClassMethod $method, KnownValues $values): ?SelfCall
    {
        $statements = $method->stmts ?? [];
        $value = count($statements) === 1 && $statements[0] instanceof Return_ ? $statements[0]->expr : null;

        while ($value instanceof MethodCall && ! ($value->var instanceof Variable && $value->var->name === 'this')) {
            $value = $value->var;
        }

        if (! $value instanceof MethodCall || ! $value->name instanceof Identifier) {
            return null;
        }

        $related = Ast::argument($value, 0, 'related');
        $named = Ast::string($related);

        return new SelfCall($value->name->toString(), Ast::className($related) ?? ($named === null ? null : ltrim($named, '\\')), self::arguments($value, $values));
    }

    /**
     * @return array<int|string, string|null>|null the arguments of the call, as
     *                                             {@see SelfCall::$arguments} holds them
     */
    private static function arguments(MethodCall $call, KnownValues $values): ?array
    {
        $arguments = [];
        $position = 0;

        foreach ($call->getRawArgs() as $argument) {
            // An unpacked argument, or the `...` of a first-class callable, leaves no position known.
            if (! $argument instanceof Arg || $argument->unpack) {
                return null;
            }

            $key = $argument->name?->toString() ?? $position++;

            if (! Ast::isNull($values->resolve($argument->value))) {
                $arguments[$key] = $values->string($argument->value);
            }
        }

        return $arguments;
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    private static function adaptations(ClassLike $class): array
    {
        $adaptations = [];

        foreach (array_merge(...array_map(static fn(TraitUse $use): array => $use->adaptations, $class->getTraitUses())) as $adaptation) {
            $method = $adaptation->method->toString();

            if ($adaptation instanceof Precedence && $adaptation->trait !== null) {
                $adaptations[strtolower($method)] = [$adaptation->trait->toString(), $method];
            } elseif ($adaptation instanceof Alias && $adaptation->newName !== null) {
                // An alias that only changes the visibility gives no new name.
                $adaptations[$adaptation->newName->toLowerString()] = [$adaptation->trait?->toString(), $method];
            }
        }

        return $adaptations;
    }

    /**
     * @return array<string, Visibility> lowercase name => the visibility an alias of the trait
     *                                   adaptations of the class states, for its new name, or
     *                                   for the method itself when it only changes the
     *                                   visibility
     */
    private static function givenVisibilities(ClassLike $class): array
    {
        $given = [];

        foreach (array_merge(...array_map(static fn(TraitUse $use): array => $use->adaptations, $class->getTraitUses())) as $adaptation) {
            $visibility = $adaptation instanceof Alias ? Visibility::of($adaptation->newModifier ?? 0) : null;

            if ($visibility !== null) {
                $given[strtolower($adaptation->newName?->toString() ?? $adaptation->method->toString())] = $visibility;
            }
        }

        return $given;
    }

    /**
     * @return list<ClassAttribute>
     */
    private static function attributes(ClassLike $class, KnownValues $values): array
    {
        $attributes = [];

        foreach ($class->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                $arguments = [];

                foreach ($attribute->args as $position => $argument) {
                    $arguments[$argument->name?->toString() ?? $position] = $values->resolve($argument->value);
                }

                $attributes[] = new ClassAttribute($attribute->name->toString(), $attribute->getStartLine(), $arguments);
            }
        }

        return $attributes;
    }
}
