<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\ClosureUse;
use PhpParser\Node\Const_;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassConst;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;

/**
 * What the source says an expression holds at one point of a method, without running it:
 * variables set by an assignment or by a foreach over a known array, and the constants and
 * property defaults of the class.
 */
final readonly class KnownValues
{
    /**
     * The most steps one question may take, nested lookups included: far more than any real
     * chain of variables and constants needs, and an end to a constant that names itself or
     * to methods that return each other.
     */
    private const int MAX_STEPS = 256;

    /**
     * The longest string a concatenation may build: far longer than any real name, and an end
     * to constants that double a long string at every step.
     */
    private const int MAX_LENGTH = 65_536;

    private const array OWN_CLASS = ['self', 'static'];

    /**
     * Type checks the source can decide for a known value, by the type they accept.
     */
    private const array TYPE_CHECKS = ['is_string' => String_::class, 'is_array' => Array_::class, 'is_int' => Int_::class];

    /**
     * @param array<string, Expr> $variables
     * @param bool $late whether the method runs for an object of another class, so that
     *                   `static` and `$this` name that class, not this one
     */
    private function __construct(
        private ClassLike $class,
        private array $variables,
        private bool $late = false,
    ) {}

    /**
     * What is known at the start of a method of the class: no variable yet, only the class's
     * constants and property defaults.
     */
    public static function in(ClassLike $class): self
    {
        return new self($class, []);
    }

    /**
     * What is known at the start of a method of the class or the trait when it runs for an
     * object of another class, a child or a class using the trait: `static::` and `$this`
     * name that object, whose constants, properties and methods may differ, so only what
     * `self::` names is known.
     */
    public static function inherited(ClassLike $class): self
    {
        return new self($class, [], true);
    }

    /**
     * What is known at the start of a method of the part when it runs for an object of the
     * class: everything in the class's own body; only what `self::` names in a parent or a
     * trait, where `static::` and `$this` name the object, as {@see self::inherited()} says.
     *
     * @param ClassLike $declaration the declaration of the part
     */
    public static function runningFor(ClassLike $declaration, ClassInfo $part, string $class): self
    {
        return ! $part->isTrait && strcasecmp(ltrim($part->name, '\\'), ltrim($class, '\\')) === 0
            ? self::in($declaration)
            : self::inherited($declaration);
    }

    /**
     * Sets the variable to the value, as an assignment does. The value is resolved now, so it
     * keeps its meaning when the variables it reads change later; a value that still depends
     * on a variable not known makes the variable unknown instead.
     */
    public function with(string $variable, Expr $value): self
    {
        $steps = self::MAX_STEPS;
        $resolved = $this->snapshot($value, $steps);

        if (! $this->isKnown($resolved)) {
            return $this->without($variable);
        }

        return new self($this->class, [...$this->variables, $variable => $resolved], $this->late);
    }

    /**
     * Sets one element of a variable that holds a known array: `$columns[] = 'slug'` or
     * `$columns['slug'] = 'string'`. The variable is forgotten when the array or the key is
     * unknown.
     *
     * @param Expr|null $key null to append, as `[]` does
     */
    public function withElement(string $variable, ?Expr $key, Expr $value): self
    {
        $array = $this->variables[$variable] ?? null;
        $entries = $array instanceof Array_ ? $this->entries($array) : null;
        $steps = self::MAX_STEPS;
        $index = $key === null ? null : $this->key($key, $steps);

        if ($entries === null || ($key !== null && $index === null)) {
            return $this->without($variable);
        }

        $entries[$index ?? $this->nextIndex($entries)] = $value;

        return $this->with($variable, new Array_(array_map(
            static fn(int|string $index, Expr $value): ArrayItem => new ArrayItem($value, Ast::literal($index)),
            array_keys($entries),
            $entries,
        )));
    }

    /**
     * Forgets the variable, after code that may change it in a way not followed.
     */
    public function without(string $variable): self
    {
        $variables = $this->variables;
        unset($variables[$variable]);

        return new self($this->class, $variables, $this->late);
    }

    /**
     * What is known after code that may change any variable, such as `extract()`.
     */
    public function withoutVariables(): self
    {
        return new self($this->class, [], $this->late);
    }

    /**
     * What a closure sees: the variables it imports with `use`, or every variable for an arrow
     * function, except those its parameters hide.
     */
    public function inside(Closure|ArrowFunction $function): self
    {
        $visible = $function instanceof ArrowFunction
            ? $this->variables
            : array_intersect_key($this->variables, array_flip(array_map(
                static fn(ClosureUse $use): string => is_string($use->var->name) ? $use->var->name : '',
                $function->uses,
            )));

        return new self($this->class, array_diff_key($visible, array_flip($this->parameters($function))), $this->late);
    }

    /**
     * What a method of the class sees when this call runs it: each parameter holds the argument
     * passed for it, as it is at the call, or its default value.
     */
    public function calling(ClassMethod $method, MethodCall $call): self
    {
        $variables = [];

        foreach ($this->parameters($method) as $position => $parameter) {
            $argument = Ast::argument($call, $position, $parameter) ?? $method->params[$position]->default;
            $steps = self::MAX_STEPS;
            $value = $argument === null ? null : $this->snapshot($argument, $steps);

            if ($value !== null && $this->isKnown($value)) {
                $variables[$parameter] = $value;
            }
        }

        return new self($this->class, $variables, $this->late);
    }

    /**
     * The expression itself, or what it stands for when the source says so.
     *
     * @return ($expression is null ? null : Expr)
     */
    public function resolve(?Expr $expression): ?Expr
    {
        $steps = self::MAX_STEPS;

        return $this->resolveWithin($expression, $steps);
    }

    /**
     * @return string|null the string the expression holds, when the source tells: a literal,
     *                     a `Post::class`, or a variable, a constant or property default of
     *                     the class, a concatenation, an array element or a `$this->method()`
     *                     that comes to one
     */
    public function string(?Expr $expression): ?string
    {
        $steps = self::MAX_STEPS;

        return $this->stringWithin($expression, $steps);
    }

    /**
     * @return list<string>|null the strings of a string or of an array of strings
     */
    public function strings(?Expr $expression): ?array
    {
        $value = $this->resolve($expression);

        if ($value instanceof String_) {
            return [$value->value];
        }

        $entries = $value instanceof Array_ ? $this->entries($value) : null;

        if ($entries === null) {
            return null;
        }

        $strings = array_map($this->string(...), array_values($entries));

        return in_array(null, $strings, true) ? null : array_values(array_filter($strings, is_string(...)));
    }

    /**
     * @return string|null the class named by the `Post::class` the expression holds, written
     *                     there or reached through a variable or a constant
     */
    public function className(?Expr $expression): ?string
    {
        return Ast::className($this->resolve($expression));
    }

    /**
     * @return bool|null the `true` or `false` the expression holds, written there or reached
     *                   through a variable or a constant; null when the source does not tell
     */
    public function bool(?Expr $expression): ?bool
    {
        return Ast::bool($this->resolve($expression));
    }

    /**
     * The result of a condition the source decides on its own: `true`, `false`, a negation, or
     * a type check such as `is_string($column)` of a known value; null when only running the
     * code could tell.
     */
    public function condition(Expr $condition): ?bool
    {
        if ($condition instanceof BooleanNot) {
            $inner = $this->condition($condition->expr);

            return $inner === null ? null : ! $inner;
        }

        if (! $condition instanceof FuncCall || ! $condition->name instanceof Name) {
            return $this->bool($condition);
        }

        $type = self::TYPE_CHECKS[$condition->name->toLowerString()] ?? null;
        $value = $this->resolve(Ast::argument($condition, 0, 'value'));

        if ($type === null || ! $this->isLiteral($value)) {
            return null;
        }

        return $value instanceof $type;
    }

    /**
     * The entries of a literal array as PHP builds it, or null when a key cannot be known.
     *
     * @return array<int|string, Expr>|null
     */
    public function entries(Array_ $array): ?array
    {
        $steps = self::MAX_STEPS;

        return $this->entriesWithin($array, $steps);
    }

    /**
     * @return ($expression is null ? null : Expr)
     */
    private function resolveWithin(?Expr $expression, int &$steps): ?Expr
    {
        while ($expression !== null && $steps > 0 && $this->standsForAnother($expression)) {
            // Spent before the step, which may ask again: a method that returns another's value.
            $steps--;
            $next = $this->step($expression, $steps);

            if ($next === null) {
                return $expression;
            }

            $expression = $next;
        }

        return $expression;
    }

    private function standsForAnother(Expr $expression): bool
    {
        return $expression instanceof Variable
            || $expression instanceof ClassConstFetch
            || $expression instanceof PropertyFetch
            || $expression instanceof StaticPropertyFetch
            || $expression instanceof MethodCall
            || $expression instanceof Concat
            || $expression instanceof ArrayDimFetch;
    }

    private function stringWithin(?Expr $expression, int &$steps): ?string
    {
        $value = $this->resolveWithin($expression, $steps);

        return $value instanceof String_ ? $value->value : $this->classString($value);
    }

    /**
     * The name a `Post::class` holds. The class `self::class` and `static::class` name depends
     * on the class whose code runs, so they hold no string the source tells.
     */
    private function classString(?Expr $value): ?string
    {
        if (! $value instanceof ClassConstFetch || ! $value->class instanceof Name || $value->class->isSpecialClassName()) {
            return null;
        }

        return Ast::className($value);
    }

    /**
     * @return array<int|string, Expr>|null
     */
    private function entriesWithin(Array_ $array, int &$steps): ?array
    {
        $entries = [];

        foreach ($array->items as $item) {
            $key = $item->key === null ? $this->nextIndex($entries) : $this->key($item->key, $steps);

            if ($item->unpack || $key === null) {
                return null;
            }

            $entries[$key] = $item->value;
        }

        return $entries;
    }

    /**
     * @param array<int|string, Expr> $entries
     *
     * @return int the key PHP gives an entry added without one: one past the largest integer
     *             key, or 0 when there is none
     */
    private function nextIndex(array $entries): int
    {
        $integers = array_filter(array_keys($entries), is_int(...));

        return $integers === [] ? 0 : max($integers) + 1;
    }

    /**
     * The value with variables and constants inside arrays resolved too, so that it keeps its
     * meaning after the variables change: `$columns = [$columns]` holds the old column.
     */
    private function snapshot(Expr $value, int &$steps): Expr
    {
        $resolved = $this->resolveWithin($value, $steps);

        if (! $resolved instanceof Array_) {
            return $resolved;
        }

        $items = [];

        foreach ($resolved->items as $item) {
            $items[] = new ArrayItem(
                $this->snapshot($item->value, $steps),
                $item->key === null ? null : $this->snapshot($item->key, $steps),
                $item->byRef,
                $item->getAttributes(),
                $item->unpack,
            );
        }

        return new Array_($items, $resolved->getAttributes());
    }

    private function isLiteral(?Expr $value): bool
    {
        return $value instanceof String_ || $value instanceof Int_ || $value instanceof Array_;
    }

    private function step(Expr $expression, int &$steps): ?Expr
    {
        return match (true) {
            $expression instanceof Variable => is_string($expression->name) ? $this->variables[$expression->name] ?? null : null,
            $expression instanceof ClassConstFetch => $this->constant($expression),
            $expression instanceof PropertyFetch => $this->property($expression),
            $expression instanceof StaticPropertyFetch => $this->staticProperty($expression),
            $expression instanceof MethodCall => $this->returned($expression, $steps),
            $expression instanceof Concat => $this->concatenated($expression, $steps),
            $expression instanceof ArrayDimFetch => $this->element($expression, $steps),
            default => null,
        };
    }

    private function constant(ClassConstFetch $fetch): ?Expr
    {
        if (! $this->namesOwnClass($fetch->class)) {
            return null;
        }

        $name = $fetch->name instanceof Identifier ? $fetch->name->toString() : null;
        $constants = array_merge(...array_map(
            static fn(ClassConst $group): array => $group->consts,
            $this->class->getConstants(),
        ));

        return array_find($constants, static fn(Const_ $constant): bool => $constant->name->toString() === $name)?->value;
    }

    private function property(PropertyFetch $fetch): ?Expr
    {
        if ($this->late || ! $this->isThis($fetch->var) || ! $fetch->name instanceof Identifier) {
            return null;
        }

        return Ast::propertyDefault($this->class, $fetch->name->toString());
    }

    /**
     * Whether the name is `self`, or `static` in a method that runs for this class itself.
     */
    private function namesOwnClass(Node $class): bool
    {
        return $class instanceof Name && in_array($class->toLowerString(), $this->late ? ['self'] : self::OWN_CLASS, true);
    }

    private function staticProperty(StaticPropertyFetch $fetch): ?Expr
    {
        if (! $this->namesOwnClass($fetch->class)) {
            return null;
        }

        return $fetch->name instanceof Identifier ? Ast::propertyDefault($this->class, $fetch->name->toString()) : null;
    }

    /**
     * What `$this->method()` returns when the method has no parameters and only returns an
     * expression, such as a list of table names.
     */
    private function returned(MethodCall $call, int &$steps): ?Expr
    {
        $name = ! $this->late && $this->isThis($call->var) && $call->getRawArgs() === [] ? Ast::methodName($call) : null;
        $method = $name === null ? null : $this->class->getMethod($name);
        $statements = $method === null || $method->params !== [] ? [] : $method->stmts ?? [];
        $return = count($statements) === 1 ? $statements[0] : null;
        $value = $return instanceof Return_ ? self::in($this->class)->resolveWithin($return->expr, $steps) : null;

        return $value === null || ! $this->isKnown($value) ? null : $value;
    }

    private function concatenated(Concat $concat, int &$steps): ?Expr
    {
        $left = $this->stringWithin($concat->left, $steps);
        $right = $left === null ? null : $this->stringWithin($concat->right, $steps);

        if ($left === null || $right === null || strlen($left) + strlen($right) > self::MAX_LENGTH) {
            return null;
        }

        return new String_($left . $right);
    }

    private function isThis(Expr $expression): bool
    {
        return $expression instanceof Variable && $expression->name === 'this';
    }

    private function element(ArrayDimFetch $fetch, int &$steps): ?Expr
    {
        $array = $this->resolveWithin($fetch->var, $steps);
        $key = $this->key($fetch->dim, $steps);
        $entries = $array instanceof Array_ && $key !== null ? $this->entriesWithin($array, $steps) : null;

        return $key === null ? null : $entries[$key] ?? null;
    }

    /**
     * @return int|string|null the key as PHP stores it: a string of decimal digits is an
     *                         integer, and a `Post::class` the name of the class
     */
    private function key(?Expr $expression, int &$steps): int|string|null
    {
        $key = $this->resolveWithin($expression, $steps);

        return $key instanceof String_ || $key instanceof Int_ ? array_key_first([$key->value => true]) : $this->classString($key);
    }

    /**
     * Whether a resolved value no longer depends on a variable of the scope it came from: it
     * holds no variable but `$this`, outside the closures in it, which keep their own scope.
     */
    private function isKnown(Expr $value): bool
    {
        $finder = new NodeFinder();
        $unread = [];

        foreach ($finder->find([$value], $this->isNeverRead(...)) as $node) {
            $parts = $node instanceof Closure || $node instanceof ArrowFunction ? [$node] : ($node instanceof CallLike ? $node->getRawArgs() : []);

            foreach ($finder->findInstanceOf($parts, Variable::class) as $variable) {
                $unread[spl_object_id($variable)] = true;
            }
        }

        return array_all(
            $finder->findInstanceOf([$value], Variable::class),
            static fn(Variable $variable): bool => $variable->name === 'this' || isset($unread[spl_object_id($variable)]),
        );
    }

    /**
     * Whether no answer ever looks inside the node: a closure, whose own scope is read when it
     * runs, or the arguments of a call of a function, a static method or a constructor, which
     * Nexus does not run, such as Schema::connection($name).
     */
    private function isNeverRead(Node $node): bool
    {
        return $node instanceof Closure || $node instanceof ArrowFunction
            || $node instanceof FuncCall || $node instanceof StaticCall || $node instanceof New_;
    }

    /**
     * @return array<int, string> parameter names by position
     */
    private function parameters(FunctionLike $function): array
    {
        $names = [];

        foreach (array_values($function->getParams()) as $position => $parameter) {
            if ($parameter->var instanceof Variable && is_string($parameter->var->name)) {
                $names[$position] = $parameter->var->name;
            }
        }

        return $names;
    }
}
