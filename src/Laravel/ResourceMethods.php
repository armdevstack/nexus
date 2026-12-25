<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\BuiltArray;
use Nexus\Php\ClassSource;
use Nexus\Php\ReturnedArrays;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;

/**
 * Reads the methods a resource declares itself, in a trait it uses or in a parent, which its
 * `toArray()` calls for the value of a field, as `'address' => $this->address()`.
 */
final readonly class ResourceMethods
{
    /**
     * The names a class calls its own static methods by, lowercase.
     */
    private const array OWN_CLASS = ['self', 'static'];

    /**
     * @param ClassSource $source reads the code of the method
     * @param ReturnedArrays $arrays reads how it builds the arrays it returns
     * @param TypeJson $types tells the JSON of the type it declares
     * @param ResourceAttributes $attributes tells the variables that hold what the resource wraps
     */
    public function __construct(
        private ClassSource $source,
        private ReturnedArrays $arrays,
        private TypeJson $types,
        private ResourceAttributes $attributes,
    ) {}

    /**
     * @return string|null the method of the resource the expression calls, lowercase; null for
     *                     one the project does not declare, and any other expression
     */
    public function called(Expr $expression, ResourceScope $scope): ?string
    {
        $isOwn = match (true) {
            $expression instanceof MethodCall => $expression->var instanceof Variable && $expression->var->name === 'this',
            $expression instanceof StaticCall => $expression->class instanceof Name && in_array($expression->class->toLowerString(), self::OWN_CLASS, true),
            default => false,
        };
        $method = $isOwn && ! $expression->isFirstClassCallable() ? Ast::methodName($expression) : null;

        return $method !== null && $scope->declares($method) ? strtolower($method) : null;
    }

    /**
     * @return ResourceMethod|null what the method returns; null when Nexus cannot read its
     *                             code, and for a method without a body or a generator
     */
    public function of(string $method, ResourceScope $scope): ?ResourceMethod
    {
        $composed = $scope->classes->composedMethod($scope->resource, $method);
        $code = $composed === null ? null : $this->source->method($scope->project, $composed->part, $composed->name);

        if ($composed === null || $code?->stmts === null || self::isGenerator($code)) {
            return null;
        }

        return new ResourceMethod(
            $code->returnType === null ? new UnknownValue() : $this->types->of($scope->classes, $code->returnType),
            $this->returns($code),
            $composed->part->location->file,
            $this->attributes->wrappedIn($code),
        );
    }

    /**
     * @return list<Expr|BuiltArray|null>
     */
    private function returns(ClassMethod $code): array
    {
        $statements = $code->stmts ?? [];
        $returns = array_map(
            static fn(Return_ $return, BuiltArray $built): Expr|BuiltArray|null => $return->expr instanceof Array_ || $return->expr instanceof Variable ? $built : $return->expr,
            Ast::ownReturns($code),
            $this->arrays->of($code),
        );
        $endsWithReturn = $statements !== [] && $statements[array_key_last($statements)] instanceof Return_;

        // PHP lets only a method that declares no type end without a return, which gives null.
        return $endsWithReturn || $code->returnType !== null ? $returns : [...$returns, null];
    }

    private static function isGenerator(ClassMethod $code): bool
    {
        return new NodeFinder()->findFirst($code->stmts ?? [], static fn(Node $node): bool => $node instanceof Yield_ || $node instanceof YieldFrom) !== null;
    }
}
