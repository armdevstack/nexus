<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ScopedNode;
use Nexus\Php\ScopedNodeFinder;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;

/**
 * Finds where code creates API resources and what it gives them: `new PostResource($post)`,
 * `PostResource::make($post)` and `PostResource::collection($posts)`, and
 * `$post->toResource(PostResource::class)` and `$posts->toResourceCollection(...)`, which
 * create the resource they are given of what they are called on.
 */
final readonly class ResourceCreations
{
    /**
     * The static methods of JsonResource that create resources of what they are given.
     */
    private const array FACTORIES = ['make', 'collection'];

    /**
     * @param QueryResults $queries tells which model the argument of a creation holds
     */
    public function __construct(
        private QueryResults $queries,
    ) {}

    /**
     * The creations of the resources in the statements of a file, in source order.
     *
     * @param array<Node> $statements the statements of the file, names resolved
     * @param array<string, string> $resources lowercase name => the resource class, for each
     *                                         resource of the project
     *
     * @return list<ResourceCreation>
     */
    public function in(ClassIndex $classes, array $statements, array $resources): array
    {
        $found = ScopedNodeFinder::find($statements, fn(Node $node): bool => $this->resource($node, $resources) !== null);
        // The places of one file share what its variables were found to hold.
        $memo = new QueryMemo();
        $creations = [];

        foreach ($found as $creation) {
            $resource = $this->resource($creation->node, $resources);

            $value = $resource === null ? null : $this->results($classes, $creation, $memo);

            if ($resource !== null) {
                $creations[] = new ResourceCreation($resource, $value?->model, $creation->node->getStartLine(), $value->shaped ?? false);
            }
        }

        return $creations;
    }

    /**
     * @param array<string, string> $resources
     *
     * @return string|null the resource the node creates; null when it creates none
     */
    private function resource(Node $node, array $resources): ?string
    {
        $class = match (true) {
            $node instanceof New_ => self::named($node->class),
            $node instanceof StaticCall => in_array(strtolower(Ast::methodName($node) ?? ''), self::FACTORIES, true) ? self::named($node->class) : null,
            $node instanceof MethodCall || $node instanceof NullsafeMethodCall => ResourceTransforms::collects($node) === null ? null : ResourceTransforms::given($node),
            default => null,
        };

        return $class === null ? null : $resources[strtolower($class)] ?? null;
    }

    /**
     * @return QueryValue|null the models what the creation creates the resource of holds: the
     *                         argument of `new` and of a static call, what `toResource()` or
     *                         `toResourceCollection()` is called on
     */
    private function results(ClassIndex $classes, ScopedNode $creation, QueryMemo $memo): ?QueryValue
    {
        $call = $creation->node;
        $wrapped = match (true) {
            $call instanceof New_ || $call instanceof StaticCall => Ast::argument($call, 0, 'resource'),
            $call instanceof MethodCall || $call instanceof NullsafeMethodCall => $call->var,
            default => null,
        };

        return $wrapped instanceof Expr ? $this->queries->resultsOf($classes, $wrapped, $creation->scope, $memo) : null;
    }

    /**
     * @return string|null the class a `new` or a static call names; null for `self`, `static`,
     *                     `parent` and a class named at runtime
     */
    private static function named(Node $class): ?string
    {
        return $class instanceof Name && ! $class->isSpecialClassName() ? $class->toString() : null;
    }

}
