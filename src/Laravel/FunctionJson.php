<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/**
 * Tells the JSON of what a call of a function of PHP gives, such as `number_format()` or
 * `strtoupper()`, by the type PHP itself declares the function to return. A function of the
 * project, of Laravel or of a package is not told.
 */
final readonly class FunctionJson
{
    /**
     * @param TypeJson $types tells the JSON of a value of a declared type
     */
    public function __construct(
        private TypeJson $types,
    ) {}

    /**
     * @return FieldValue the JSON of what the call gives, `false` or null among it where the
     *                    function may return it; unknown for a function PHP does not define,
     *                    one that returns an array or a value of any type, and
     *                    `strtoupper(...)`, which gives a closure
     */
    public function of(ClassIndex $classes, FuncCall $call): FieldValue
    {
        $name = $call->name instanceof Name && ! $call->isFirstClassCallable() ? $call->name->toString() : null;
        $function = $name !== null && function_exists($name) ? new ReflectionFunction($name) : null;

        // Nexus runs beside its own packages, whose functions the project may not have.
        return $function !== null && $function->isInternal() ? $this->ofType($classes, $function->getReturnType()) : new UnknownValue();
    }

    private function ofType(ClassIndex $classes, ?ReflectionType $type): FieldValue
    {
        if ($type instanceof ReflectionUnionType) {
            return UnionValue::of(...array_map(fn(ReflectionType $member): FieldValue => $this->ofType($classes, $member), $type->getTypes()));
        }

        if (! $type instanceof ReflectionNamedType) {
            return new UnknownValue();
        }

        $json = $this->types->of($classes, $type->isBuiltin() ? new Identifier($type->getName()) : new Name($type->getName()));

        return $type->allowsNull() ? UnionValue::of($json, ScalarValue::Null) : $json;
    }
}
