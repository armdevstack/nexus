<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;
use Nexus\Php\ContainerRequests;
use Nexus\Php\Dispatches;
use Nexus\Php\FetchedObjects;
use Nexus\Php\FrameworkCalls;
use Nexus\Php\FrameworkProperties;
use Nexus\Php\FunctionScope;
use Nexus\Php\KeptClosures;
use Nexus\Php\ScopeFetches;
use Override;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticCall;

/**
 * The calls Laravel offers to ask its service container for an object, to find a model with a
 * query, to hand it a job, a mail, a notification or an event, and to register a closure for
 * an event of a model, and the properties through which a model gives the models its
 * relations load.
 */
final readonly class LaravelCalls implements FrameworkCalls
{
    /**
     * @param ContainerRequests $container tells the objects code asks the service container for
     * @param Dispatches $dispatches tells the objects code hands Laravel to run
     * @param FetchedObjects $queries tells the model a query finds
     * @param KeptClosures $closures tells the event of a model a closure is registered for
     * @param FrameworkProperties $properties tells the model a relation of a model gives for a
     *                                        property named after it
     */
    public function __construct(
        private ContainerRequests $container,
        private Dispatches $dispatches,
        private FetchedObjects $queries,
        private KeptClosures $closures,
        private FrameworkProperties $properties,
    ) {}

    /**
     * What the expression asks the service container for, as {@see ContainerHelpers} tells it.
     */
    #[Override]
    public function requested(Expr $expression): ?string
    {
        return $this->container->requested($expression);
    }

    /**
     * The objects the call hands Laravel or creates for it, as {@see DispatchCalls} tells them.
     */
    #[Override]
    public function dispatched(Expr $call, ScopeFetches $fetches): array
    {
        return $this->dispatches->dispatched($call, $fetches);
    }

    /**
     * The model the expression finds, as {@see QueryResults} tells it.
     */
    #[Override]
    public function fetched(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string
    {
        return $this->queries->fetched($classes, $expression, $scope);
    }

    /**
     * The model of the query the expression is, as {@see QueryResults} tells it.
     */
    #[Override]
    public function queried(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string
    {
        return $this->queries->queried($classes, $expression, $scope);
    }

    /**
     * The model whose instances the expression holds, as {@see QueryResults} tells it.
     */
    #[Override]
    public function held(ClassIndex $classes, Expr $expression, FunctionScope $scope): ?string
    {
        return $this->queries->held($classes, $expression, $scope);
    }

    /**
     * The model a relation of a model gives for the property, as {@see ModelRelations} tells
     * it.
     */
    #[Override]
    public function propertyTypes(ClassIndex $classes, string $class, string $property): array
    {
        return $this->properties->propertyTypes($classes, $class, $property);
    }

    /**
     * The event of a model the call registers its closures for, as {@see ModelEventClosures}
     * tells it.
     */
    #[Override]
    public function keptAs(StaticCall $call): ?string
    {
        return $this->closures->keptAs($call);
    }
}
