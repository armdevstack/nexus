<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;

/**
 * `toResource()` and `toResourceCollection()`, which models and collections take from
 * `TransformsToResource` and `TransformsToResourceCollection` to turn themselves into a JSON
 * resource, or a collection of resources: given the resource, they create it as its `make()`
 * or its `collection()` does; given none, Laravel picks it, as {@see ApiResources} tells.
 */
final readonly class ResourceTransforms
{
    /**
     * The methods, lowercase => whether the resource is created as a collection, by its
     * `collection()`.
     */
    private const array COLLECTS = ['toresource' => false, 'toresourcecollection' => true];

    /**
     * The name of the parameter of both methods that takes the resource.
     */
    private const string RESOURCE_CLASS = 'resourceClass';

    /**
     * Whether the call turns what it is made on into a collection of resources: true for
     * `toResourceCollection()`, false for `toResource()`, null for any other method.
     */
    public static function collects(MethodCall|NullsafeMethodCall $call): ?bool
    {
        return self::COLLECTS[strtolower(Ast::methodName($call) ?? '')] ?? null;
    }

    /**
     * The argument that gives the call its resource; null when it is given none, so that
     * Laravel picks the resource.
     */
    public static function argument(MethodCall|NullsafeMethodCall $call): ?Expr
    {
        return Ast::argument($call, 0, self::RESOURCE_CLASS);
    }

    /**
     * The resource the call is given, by `::class` or as a string, without a leading
     * backslash; null when it is given none, or one the source does not spell out.
     */
    public static function given(MethodCall|NullsafeMethodCall $call): ?string
    {
        $argument = self::argument($call);
        $class = ltrim(Ast::className($argument) ?? Ast::string($argument) ?? '', '\\');

        return $class === '' ? null : $class;
    }
}
