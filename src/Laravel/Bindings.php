<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ContainerRequests;
use Nexus\Php\KnownValues;
use Nexus\Php\Unroller;
use PhpParser\Node;
use PhpParser\Node\Attribute;
use PhpParser\Node\AttributeGroup;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;

/**
 * Finds the bindings code registers in Laravel's service container: `bind()`, `singleton()`,
 * `scoped()` and their `...If()` forms, `instance()` and `alias()`, called on the container or
 * the `App` facade, the `$bindings` and `$singletons` of a service provider, and the `#[Bind]`
 * and `#[BindWhen]` attributes of a class or an interface. What a binding names is read as
 * the source tells it: written there, or through a constant or a property default of the
 * class, or a variable of a foreach over a known array, once for each of its entries.
 */
final readonly class Bindings
{
    /**
     * The methods that bind a name => the name of the parameter that says what to build.
     */
    private const array BINDING_METHODS = [
        'bind' => 'concrete',
        'bindif' => 'concrete',
        'singleton' => 'concrete',
        'singletonif' => 'concrete',
        'scoped' => 'concrete',
        'scopedif' => 'concrete',
        'instance' => 'instance',
    ];

    /**
     * The method that binds a name to the very object, or value, it is given.
     */
    private const string INSTANCE_METHOD = 'instance';

    /**
     * The method that makes a second name resolve what the first one does.
     */
    private const string ALIAS_METHOD = 'alias';

    /**
     * The properties a service provider lists bindings in, each name => what to build.
     */
    private const array PROPERTIES = ['bindings', self::SINGLETONS];

    private const string SINGLETONS = 'singletons';

    /**
     * The attributes that bind the class or the interface they are on to the class their first
     * argument names, lowercase once resolved: the container reads them when the project binds
     * the name in no other way.
     */
    private const array BIND_ATTRIBUTES = ['illuminate\container\attributes\bind', 'illuminate\container\attributes\bindwhen'];

    /**
     * The names that stand for the class the code is in, lowercase, which Laravel never binds
     * a closure to.
     */
    private const array OWN_CLASS = ['self', 'static'];

    /**
     * @param ServiceContainer $container tells a call made on the container
     * @param ContainerRequests $requests tells what a closure asks the container for
     * @param Unroller $unroller tells what is known as each walk of a loop around a binding
     *                           starts
     */
    public function __construct(
        private ServiceContainer $container,
        private ContainerRequests $requests,
        private Unroller $unroller,
    ) {}

    /**
     * @param ClassLike $declaration its names resolved: a class, or a trait it uses
     * @param string $file the file of the declaration, relative to the project root
     * @param string $class the class the code is part of, which `self` and `static` name
     *
     * @return list<Binding> the bindings of its calls in source order, a call in a loop over a
     *                       known array once for each entry, then those of its properties
     */
    public function in(ClassLike $declaration, string $file, string $class): array
    {
        $values = self::known($declaration, $class);
        $bindings = [];

        foreach ($this->calls($declaration, $values) as [$call, $known]) {
            array_push($bindings, ...$this->ofCall($call, $file, $known));
        }

        return array_map(
            static fn(Binding $binding): Binding => new Binding($binding->name, $binding->isClass, self::resolved($binding->concretes, $class), $binding->isRead, $binding->location),
            [...$bindings, ...$this->ofProperties($declaration, $file, $values)],
        );
    }

    /**
     * The bindings the `#[Bind]` and `#[BindWhen]` attributes of the class or the interface
     * declare: each concrete one may build, whatever the environment or the condition, as
     * `Container::getConcreteBindingFromAttributes()` picks one of them.
     *
     * @param ClassLike $declaration its names resolved
     * @param string $file the file of the declaration, relative to the project root
     *
     * @return list<Binding> none for a declaration without such an attribute
     */
    public function declared(ClassLike $declaration, string $file): array
    {
        $name = $declaration->namespacedName?->toString();
        $attributes = array_merge(...array_map(static fn(AttributeGroup $group): array => $group->attrs, $declaration->attrGroups));
        $bindings = [];

        foreach ($name === null ? [] : $attributes as $attribute) {
            if (in_array($attribute->name->toLowerString(), self::BIND_ATTRIBUTES, true)) {
                $concrete = $this->name(self::attributeArgument($attribute, 'concrete'), KnownValues::in($declaration));
                $bindings[] = new Binding($name, true, $concrete === null ? [] : [$concrete], $concrete !== null, new SourceLocation($file, $attribute->getStartLine()));
            }
        }

        return $bindings;
    }

    /**
     * @param string $file the file of the declaration, relative to the project root
     *
     * @return array<string, SourceLocation> each of `$bindings` and `$singletons` the
     *                                       declaration gives a value Nexus cannot read as
     *                                       a list, such as a constant of another class =>
     *                                       where
     */
    public function unreadLists(ClassLike $declaration, string $file): array
    {
        return array_map(static fn(int $line): SourceLocation => new SourceLocation($file, $line), Ast::unreadArrays($declaration, self::PROPERTIES));
    }

    /**
     * @return KnownValues what is known as a method of the declaration starts: the constants
     *                     and the property defaults of the class itself, only what `self::`
     *                     names in a trait it uses, whose `$this` is an object of the class
     */
    private static function known(ClassLike $declaration, string $class): KnownValues
    {
        return strcasecmp((string) $declaration->namespacedName, ltrim($class, '\\')) === 0 ? KnownValues::in($declaration) : KnownValues::inherited($declaration);
    }

    /**
     * @return list<array{MethodCall|StaticCall, KnownValues}> each binding call of the
     *                                                         declaration in source order,
     *                                                         with what is known as it runs:
     *                                                         once for each walk of the
     *                                                         loops around it
     */
    private function calls(ClassLike $declaration, KnownValues $values): array
    {
        $finder = new NodeFinder();
        $isCall = fn(Node $node): bool => ($node instanceof MethodCall || $node instanceof StaticCall) && $this->isBinding($node);
        $loops = [];

        foreach ($finder->findInstanceOf($declaration, Foreach_::class) as $loop) {
            foreach ($finder->find($loop->stmts, $isCall) as $call) {
                $loops[spl_object_id($call)][] = $loop;
            }
        }

        $calls = [];

        foreach ($finder->find($declaration, $isCall) as $call) {
            if (! $call instanceof MethodCall && ! $call instanceof StaticCall) {
                continue;
            }

            foreach ($this->walks($loops[spl_object_id($call)] ?? [], $values) as $known) {
                $calls[] = [$call, $known];
            }
        }

        return $calls;
    }

    private function isBinding(MethodCall|StaticCall $call): bool
    {
        $method = strtolower(Ast::methodName($call) ?? '');

        return (isset(self::BINDING_METHODS[$method]) || $method === self::ALIAS_METHOD) && $this->container->isCalled($call);
    }

    /**
     * @param list<Foreach_> $loops the loops around a call, the outermost first
     *
     * @return list<KnownValues> what is known in each walk of the loops, their variables set
     *                           to an entry of each known array they walk; one with them
     *                           forgotten for an array the source does not tell, none for a
     *                           known empty one
     */
    private function walks(array $loops, KnownValues $values): array
    {
        $walks = [$values];

        foreach ($loops as $loop) {
            $walks = array_merge(...array_map(fn(KnownValues $known): array => $this->unroller->walks($loop, $known, count($walks)), $walks));
        }

        return $walks;
    }

    /**
     * @return list<Binding> one binding, or one for each class the return type of a closure
     *                       bound without a name declares
     */
    private function ofCall(MethodCall|StaticCall $call, string $file, KnownValues $values): array
    {
        $location = new SourceLocation($file, $call->getStartLine());
        $method = strtolower(Ast::methodName($call) ?? '');
        $abstract = Ast::argument($call, 0, 'abstract');

        if ($method === self::ALIAS_METHOD) {
            $target = $this->name($abstract, $values);

            return [$this->binding(Ast::argument($call, 1, 'alias'), $target === null ? Concretes::unread() : new Concretes([$target]), $location, $values)];
        }

        if ($method === self::INSTANCE_METHOD) {
            return [$this->binding($abstract, $this->instance(Ast::argument($call, 1, 'instance'), $values), $location, $values)];
        }

        if ($abstract instanceof Closure || $abstract instanceof ArrowFunction) {
            return $this->byReturnTypes($abstract, $location, $values);
        }

        $concrete = Ast::argument($call, 1, self::BINDING_METHODS[$method]);

        // Without a concrete, the container builds the class the name is.
        return [$this->binding($abstract, $concrete === null ? new Concretes() : $this->concretes($concrete, $values), $location, $values)];
    }

    /**
     * A closure bound without a name binds each class its return type declares, as
     * `Container::bindBasedOnClosureReturnTypes()` does, to what the closure returns: the
     * classes its returns build when Nexus reads them all, else an object of the class
     * itself. Laravel binds no class of an intersection, nor `self` or `static`.
     *
     * @return list<Binding>
     */
    private function byReturnTypes(Closure|ArrowFunction $closure, SourceLocation $location, KnownValues $values): array
    {
        $types = $closure->returnType instanceof IntersectionType ? [] : array_values(array_filter(
            Ast::typeNames($closure->returnType),
            static fn(string $type): bool => ! in_array(strtolower($type), self::OWN_CLASS, true),
        ));
        $built = $this->built($closure, $values);
        $concretes = $built->isRead ? $built->classes : [];

        return $types === []
            ? [new Binding(null, false, [], false, $location)]
            : array_map(static fn(string $type): Binding => new Binding($type, true, $concretes, true, $location), $types);
    }

    /**
     * The bindings `$bindings` and `$singletons` list, also through a constant of the class
     * itself; a class `$singletons` lists without a name binds itself, as
     * `Application::register()` binds it.
     *
     * @return list<Binding>
     */
    private function ofProperties(ClassLike $declaration, string $file, KnownValues $values): array
    {
        $bindings = [];

        foreach (self::PROPERTIES as $property) {
            $value = Ast::propertyValue($declaration, $property);

            foreach ($value instanceof Array_ ? $value->items : [] as $item) {
                $name = $item->key ?? ($property === self::SINGLETONS ? $item->value : null);
                $bindings[] = $this->binding($name, $this->concretes($item->value, $values), new SourceLocation($file, $item->getStartLine()), $values);
            }
        }

        return $bindings;
    }

    private function binding(?Expr $name, Concretes $concretes, SourceLocation $location, KnownValues $values): Binding
    {
        return new Binding($this->name($name, $values), $values->className($name) !== null, $concretes->classes, $concretes->isRead, $location);
    }

    /**
     * @return string|null the class or the other name the expression holds, as the source
     *                     tells it
     */
    private function name(?Expr $name, KnownValues $values): ?string
    {
        return $values->className($name) ?? $values->string($name);
    }

    /**
     * @param list<string> $containerVariables the variables that hold the container, such as
     *                                         the `$app` a closure is given
     *
     * @return Concretes what the container builds for the expression
     */
    private function concretes(Expr $concrete, KnownValues $values, array $containerVariables = []): Concretes
    {
        $named = $this->name($concrete, $values) ?? $this->created($concrete, $values) ?? $this->requested($concrete, $containerVariables, $values);

        return match (true) {
            $named !== null => new Concretes([$named]),
            $concrete instanceof Closure || $concrete instanceof ArrowFunction => $this->returned($concrete, $values),
            default => Concretes::unread(),
        };
    }

    /**
     * @return Concretes what the closure's returns build when Nexus reads them all, as it
     *                   tells the class better than a return type that names an interface,
     *                   else the classes its return type names, else what Nexus read of its
     *                   returns
     */
    private function returned(Closure|ArrowFunction $closure, KnownValues $values): Concretes
    {
        $built = $this->built($closure, $values);
        $declared = Ast::typeNames($closure->returnType);

        return $built->isRead || $declared === [] ? $built : new Concretes($declared);
    }

    /**
     * @param KnownValues $values what is known where the closure is written, of which it sees
     *                            what it imports
     *
     * @return Concretes the classes and names each return of the closure builds, read when
     *                   it has any and Nexus read them all
     */
    private function built(Closure|ArrowFunction $closure, KnownValues $values): Concretes
    {
        // Laravel calls the closure with the container and the parameters of make().
        $container = $closure->params !== [] && $closure->params[0]->var instanceof Variable && is_string($closure->params[0]->var->name) ? [$closure->params[0]->var->name] : [];
        $inside = $values->inside($closure);
        $returns = array_map(
            fn(Return_ $return): Concretes => $return->expr === null ? Concretes::unread() : $this->concretes($return->expr, $inside, $container),
            Ast::ownReturns($closure),
        );

        return new Concretes(
            array_values(array_unique(array_merge(...array_map(static fn(Concretes $concretes): array => $concretes->classes, $returns)))),
            $returns !== [] && array_all($returns, static fn(Concretes $concretes): bool => $concretes->isRead),
        );
    }

    /**
     * @return Expr|null the first argument of the attribute, or the one given by the name
     */
    private static function attributeArgument(Attribute $attribute, string $name): ?Expr
    {
        foreach ($attribute->args as $position => $argument) {
            if ($argument->name?->toString() === $name || ($argument->name === null && $position === 0)) {
                return $argument->value;
            }
        }

        return null;
    }

    /**
     * @param list<string> $concretes
     *
     * @return list<string> the concretes, `self` and `static` taken for the class the binding
     *                      is declared in, as PHP resolves them there
     */
    private static function resolved(array $concretes, string $class): array
    {
        return array_values(array_unique(array_map(
            static fn(string $concrete): string => in_array(strtolower($concrete), self::OWN_CLASS, true) ? $class : $concrete,
            $concretes,
        )));
    }

    /**
     * @return Concretes the class of the object `instance()` is given, created with `new` or
     *                   asked of the container; nothing to follow, and nothing unread, for a
     *                   value that is never an object, such as a path or an array, which is no
     *                   name of a class here
     */
    private function instance(?Expr $value, KnownValues $values): Concretes
    {
        if ($value !== null && Ast::isPlainValue($value)) {
            return new Concretes();
        }

        $class = $value === null ? null : $this->created($value, $values) ?? $this->requested($value, [], $values);

        return $class === null ? Concretes::unread() : new Concretes([$class]);
    }

    /**
     * @return string|null the class `new` creates, named there or held by a variable or a
     *                     constant, as in `new $repository()`
     */
    private function created(Expr $expression, KnownValues $values): ?string
    {
        // An anonymous class has no name to bind.
        if (! $expression instanceof New_ || $expression->class instanceof Class_) {
            return null;
        }

        return $expression->class instanceof Name ? $expression->class->toString() : $this->name($expression->class, $values);
    }

    /**
     * @param list<string> $containerVariables
     */
    private function requested(Expr $expression, array $containerVariables, KnownValues $values): ?string
    {
        $name = match (true) {
            $expression instanceof MethodCall => $this->container->isCalled($expression, $containerVariables) ? $this->container->resolvedName($expression) : null,
            $expression instanceof ArrayDimFetch => $this->container->indexedName($expression, $containerVariables),
            default => null,
        };

        return $this->requests->requested($expression) ?? $this->name($name, $values);
    }
}
