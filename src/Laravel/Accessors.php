<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * Finds the accessor Eloquent calls to read an attribute of a model, as
 * HasAttributes::transformModelValue() does: a `get{Studly}Attribute()` method first, else a
 * `{camel}()` method declared to return an Attribute that it makes with a getter.
 */
final readonly class Accessors
{
    /**
     * Attribute's factories that take a getter; `Attribute::set()` makes none.
     */
    private const array GETTER_FACTORIES = ['make', 'get'];

    /**
     * @param Naming $naming the method names Eloquent derives from the attribute
     * @param ClassSource $source reads the code of the accessor
     * @param EloquentAttribute $attribute recognizes the Attribute an accessor method makes
     */
    public function __construct(
        private Naming $naming,
        private ClassSource $source,
        private EloquentAttribute $attribute,
    ) {}

    /**
     * The accessor of the attribute, declared in the model, a trait it uses or a parent of the
     * project; null when it has none, and Eloquent reads the value as it is or casts it.
     *
     * @param string $attribute the attribute as Eloquent keys it, the column name for a column
     */
    public function find(Project $project, ClassIndex $classes, string $model, string $attribute): ?Accessor
    {
        $legacyName = 'get' . $this->naming->studly($attribute) . 'Attribute';
        $legacy = $this->adapted($classes, $model, $legacyName) ?? $this->legacy($project, $classes, $model, $legacyName);

        if ($legacy !== null) {
            return $legacy;
        }

        $name = $this->naming->camel($attribute);
        $adapted = $this->adapted($classes, $model, $name);

        if ($adapted !== null) {
            return $adapted;
        }

        $declaration = $this->declaration($project, $classes, $model, $name);

        return $declaration === null ? null : $this->attributeAccessor(...$declaration);
    }

    /**
     * An accessor Nexus cannot read, for a method whose trait adaptations decide which
     * declaration PHP runs; null when none do.
     */
    private function adapted(ClassIndex $classes, string $model, string $name): ?Accessor
    {
        $part = $classes->adaptingPart($model, $name);

        return $part === null ? null : new Accessor(
            "{$part->name}::{$name}()",
            $part->location,
            doubt: "Nexus cannot tell which method PHP runs for the accessor {$name}(): the trait adaptations of {$part->name} decide it.",
        );
    }

    private function legacy(Project $project, ClassIndex $classes, string $model, string $name): ?Accessor
    {
        $declaration = $this->declaration($project, $classes, $model, $name);

        if ($declaration === null) {
            return null;
        }

        [$part, $method] = $declaration;

        return $this->receiving($part, $method, $method, $method->params[0] ?? null);
    }

    /**
     * @return array{ClassInfo, ClassMethod}|null the class or trait whose method PHP runs, and
     *                                            the method
     */
    private function declaration(Project $project, ClassIndex $classes, string $model, string $name): ?array
    {
        $part = $classes->declaringPart($model, $name);
        $method = $part === null ? null : $this->source->method($project, $part, $name);

        return $part === null || $method === null ? null : [$part, $method];
    }

    private function attributeAccessor(ClassInfo $part, ClassMethod $method): ?Accessor
    {
        if (! $this->attribute->isReturnedBy($method)) {
            return null;
        }

        $attribute = $this->attribute->madeBy($method);

        if ($attribute === null) {
            return $this->unreadable($part, $method);
        }

        if ($attribute instanceof StaticCall && ! in_array(strtolower(Ast::methodName($attribute) ?? ''), self::GETTER_FACTORIES, true)) {
            return null;
        }

        $getter = Ast::argument($attribute, 0, 'get');

        return match (true) {
            $getter === null, Ast::isNull($getter) => null,
            $getter instanceof Closure, $getter instanceof ArrowFunction => $this->receiving($part, $method, $getter, $getter->params[0] ?? null),
            default => $this->unreadable($part, $method),
        };
    }

    /**
     * @param FunctionLike $function the method or the closure that receives the value
     * @param Param|null $value its parameter for the value, the first one
     */
    private function receiving(ClassInfo $part, ClassMethod $method, FunctionLike $function, ?Param $value): Accessor
    {
        return new Accessor(
            "{$part->name}::{$method->name}()",
            $function === $method ? $this->location($part, $method) : new SourceLocation($part->location->file, $function->getStartLine()),
            $value?->type === null ? null : Ast::typeText($value->type),
            $value !== null && ! Ast::allowsNull($value),
            $function->getReturnType(),
        );
    }

    private function unreadable(ClassInfo $part, ClassMethod $method): Accessor
    {
        return new Accessor(
            "{$part->name}::{$method->name}()",
            $this->location($part, $method),
            doubt: "Nexus cannot read what the accessor {$part->name}::{$method->name}() takes: it reads a getter that is a closure passed to Attribute::make(), Attribute::get() or new Attribute() in the only return statement of the method, at its end.",
        );
    }

    private function location(ClassInfo $part, ClassMethod $method): SourceLocation
    {
        return $part->methodLocation($method->name->toString()) ?? $part->location;
    }
}
