<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Const_;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\Cast\Object_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\UnaryPlus;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\IntersectionType;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\PropertyItem;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\UnionType;
use PhpParser\NodeFinder;

/**
 * Reads php-parser nodes as the source writes them: the method a call names, its arguments,
 * literal values and the classes of a type. Variables and constants are not followed here;
 * {@see KnownValues} follows them.
 */
final class Ast
{
    /**
     * The names a class is written by from inside itself, lowercase.
     */
    private const array OWN_CLASS = ['self', 'static'];

    /**
     * @return string|null the method the call names, as written; null for a name computed at
     *                     runtime, such as `$table->{$type}()`
     */
    public static function methodName(MethodCall|NullsafeMethodCall|StaticCall $call): ?string
    {
        return $call->name instanceof Identifier ? $call->name->toString() : null;
    }

    /**
     * The value of the argument passed at a position or by its parameter name.
     */
    public static function argument(MethodCall|NullsafeMethodCall|StaticCall|FuncCall|New_ $call, int $position, string $name): ?Expr
    {
        $index = 0;

        foreach (self::args($call) as $argument) {
            if ($argument->unpack) {
                return null;
            }

            if ($argument->name !== null && $argument->name->toString() === $name) {
                return $argument->value;
            }

            if ($argument->name === null && $index++ === $position) {
                return $argument->value;
            }
        }

        return null;
    }

    /**
     * @return list<Expr> every argument value in source order; empty for a first-class callable
     */
    public static function arguments(MethodCall|StaticCall $call): array
    {
        return array_map(static fn(Arg $argument): Expr => $argument->value, self::args($call));
    }

    /**
     * The literal node of an integer or a string, such as an array key written back as code.
     */
    public static function literal(int|string $value): Int_|String_
    {
        return is_int($value) ? new Int_($value) : new String_($value);
    }

    /**
     * @return string|null the value of a literal string; null for any other expression, a
     *                     variable or a constant included
     */
    public static function string(?Expr $expression): ?string
    {
        return $expression instanceof String_ ? $expression->value : null;
    }

    /**
     * Whether the expression is the constant `null`, written in any case.
     */
    public static function isNull(?Expr $expression): bool
    {
        return $expression instanceof ConstFetch && $expression->name->toLowerString() === 'null';
    }

    /**
     * @return bool|null the value of the constant `true` or `false`, written in any case; null
     *                   for any other expression
     */
    public static function bool(?Expr $expression): ?bool
    {
        if (! $expression instanceof ConstFetch) {
            return null;
        }

        return match ($expression->name->toLowerString()) {
            'true' => true,
            'false' => false,
            default => null,
        };
    }

    /**
     * @return list<string>|null the strings of a literal string or a literal array of strings
     */
    public static function strings(?Expr $expression): ?array
    {
        $string = self::string($expression);

        if ($string !== null) {
            return [$string];
        }

        if (! $expression instanceof Array_) {
            return null;
        }

        $strings = [];

        foreach ($expression->items as $item) {
            $value = self::string($item->value);

            if ($value === null) {
                return null;
            }

            $strings[] = $value;
        }

        return $strings;
    }

    /**
     * @return list<string> the classes a type declaration allows, fully qualified; builtin
     *                      types are left out
     */
    public static function typeNames(?Node $type): array
    {
        return match (true) {
            $type instanceof Name => [$type->toString()],
            $type instanceof NullableType => self::typeNames($type->type),
            $type instanceof UnionType, $type instanceof IntersectionType => array_merge(...array_map(self::typeNames(...), $type->types)),
            default => [],
        };
    }

    /**
     * Whether the expression gives a value that is never an object: a string, a number, a
     * boolean, null, an array, a constant, or what an operator other than `??` or a cast other
     * than `(object)` makes of values.
     */
    public static function isPlainValue(Expr $expression): bool
    {
        return match (true) {
            $expression instanceof Scalar, $expression instanceof Array_, $expression instanceof ConstFetch, $expression instanceof BooleanNot => true,
            $expression instanceof UnaryMinus, $expression instanceof UnaryPlus => true,
            $expression instanceof BinaryOp => ! $expression instanceof Coalesce,
            $expression instanceof Cast => ! $expression instanceof Object_,
            default => false,
        };
    }

    /**
     * Whether PHP lets the parameter receive null: it declares no type, a type that includes
     * `null` or `mixed`, or a default of null, which makes its type nullable.
     */
    public static function allowsNull(Param $param): bool
    {
        return $param->type === null || self::isNull($param->default) || self::typeAllowsNull($param->type);
    }

    /**
     * A type declaration as the source would write it with its classes imported, such as
     * `?string`, `int|float` or `Carbon`.
     */
    public static function typeText(Node $type): string
    {
        return match (true) {
            $type instanceof NullableType => '?' . self::typeText($type->type),
            $type instanceof UnionType => implode('|', array_map(
                static fn(Node $part): string => $part instanceof IntersectionType ? '(' . self::typeText($part) . ')' : self::typeText($part),
                $type->types,
            )),
            $type instanceof IntersectionType => implode('&', array_map(self::typeText(...), $type->types)),
            $type instanceof Name => $type->getLast(),
            $type instanceof Identifier => $type->toString(),
            default => '',
        };
    }

    /**
     * @return string|null the class a `Post::class` expression names, as the parser resolved
     *                     it; null for any other expression, such as `$model::class`
     */
    public static function className(?Expr $expression): ?string
    {
        if (! $expression instanceof ClassConstFetch || ! $expression->class instanceof Name) {
            return null;
        }

        if (! $expression->name instanceof Identifier || $expression->name->toLowerString() !== 'class') {
            return null;
        }

        return $expression->class->toString();
    }

    /**
     * The default the class or the trait declares for its property, such as the array of
     * `protected $casts = [...]`; null when it declares the property without one, or not at all.
     */
    public static function propertyDefault(ClassLike $class, string $name): ?Expr
    {
        $items = $class->getProperty($name)->props ?? [];

        return array_find($items, static fn(PropertyItem $item): bool => $item->name->toString() === $name)?->default;
    }

    /**
     * The default the class or the trait gives its property, the value of a constant of its
     * own when the default names one, as `protected $listen = self::LISTEN` does.
     */
    public static function propertyValue(ClassLike $class, string $name): ?Expr
    {
        $default = self::propertyDefault($class, $name);
        $own = $default instanceof ClassConstFetch && $default->class instanceof Name && in_array($default->class->toLowerString(), self::OWN_CLASS, true);
        $constant = $own && $default->name instanceof Identifier ? self::constantValue($class, $default->name->toString()) : null;

        return $constant ?? $default;
    }

    /**
     * @param list<string> $properties
     *
     * @return array<string, int> each of the properties the class or the trait gives a value
     *                            other than an array or null, read as {@see propertyValue()}
     *                            reads it, such as a constant of another class => the line
     *                            of the value
     */
    public static function unreadArrays(ClassLike $class, array $properties): array
    {
        $unread = [];

        foreach ($properties as $property) {
            $value = self::propertyValue($class, $property);

            if ($value !== null && ! $value instanceof Array_ && ! self::isNull($value)) {
                $unread[$property] = $value->getStartLine();
            }
        }

        return $unread;
    }

    /**
     * The value the class or the trait gives its constant, such as the string of
     * `const CREATED_AT = 'created'`; null when it does not declare the constant.
     */
    public static function constantValue(ClassLike $class, string $name): ?Expr
    {
        foreach ($class->getConstants() as $constants) {
            $constant = array_find($constants->consts, static fn(Const_ $constant): bool => $constant->name->toString() === $name);

            if ($constant !== null) {
                return $constant->value;
            }
        }

        return null;
    }

    /**
     * @return list<Return_> the return statements of the function itself, leaving out those of
     *                       the closures and classes declared inside it
     */
    public static function ownReturns(FunctionLike $function): array
    {
        $finder = new NodeFinder();
        $statements = $function->getStmts() ?? [];
        $nested = [];

        foreach ($finder->find($statements, static fn(Node $node): bool => $node instanceof FunctionLike || $node instanceof ClassLike) as $inner) {
            foreach ($finder->findInstanceOf([$inner], Return_::class) as $return) {
                $nested[spl_object_id($return)] = true;
            }
        }

        return array_values(array_filter(
            $finder->findInstanceOf($statements, Return_::class),
            static fn(Return_ $return): bool => ! isset($nested[spl_object_id($return)]),
        ));
    }

    /**
     * @return list<string> the classes the function itself returns objects or names of, as
     *                      written: an object created with `new`, also after calls made on it,
     *                      a `::class` name, and those in a list or in any branch of a
     *                      condition it returns
     */
    public static function returnedClasses(FunctionLike $function): array
    {
        $classes = array_map(static fn(Return_ $return): array => self::classesIn($return->expr), self::ownReturns($function));

        return array_values(array_unique(array_merge(...$classes)));
    }

    /**
     * What the function gives back when its only return statement ends it; null when it has
     * another return, so that what it gives depends on the run, or ends otherwise.
     */
    public static function returnedAtEnd(FunctionLike $function): ?Expr
    {
        $statements = $function->getStmts() ?? [];
        $last = $statements === [] ? null : $statements[array_key_last($statements)];

        return $last instanceof Return_ && self::ownReturns($function) === [$last] ? $last->expr : null;
    }

    /**
     * @return list<string> the classes the expression stands for an object or a name of
     */
    private static function classesIn(?Expr $expression): array
    {
        $name = self::className($expression);

        return match (true) {
            $name !== null => [$name],
            $expression instanceof New_ => $expression->class instanceof Name ? [$expression->class->toString()] : [],
            $expression instanceof MethodCall || $expression instanceof NullsafeMethodCall => self::classesIn($expression->var),
            $expression instanceof Array_ => array_merge(...array_map(static fn(?ArrayItem $item): array => self::classesIn($item?->value), $expression->items)),
            $expression instanceof Ternary => [...self::classesIn($expression->if ?? $expression->cond), ...self::classesIn($expression->else)],
            $expression instanceof Match_ => array_merge(...array_map(static fn(MatchArm $arm): array => self::classesIn($arm->body), $expression->arms)),
            default => [],
        };
    }

    private static function typeAllowsNull(Node $type): bool
    {
        return match (true) {
            $type instanceof NullableType => true,
            $type instanceof Identifier => in_array($type->toLowerString(), ['mixed', 'null'], true),
            $type instanceof UnionType => array_any($type->types, self::typeAllowsNull(...)),
            default => false,
        };
    }

    /**
     * @return list<Arg>
     */
    private static function args(MethodCall|NullsafeMethodCall|StaticCall|FuncCall|New_ $call): array
    {
        $arguments = [];

        foreach ($call->getRawArgs() as $argument) {
            if ($argument instanceof Arg) {
                $arguments[] = $argument;
            }
        }

        return $arguments;
    }
}
