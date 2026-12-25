<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;

/**
 * Tells which controller method a route action runs, as Router::convertToControllerAction()
 * and RouteAction::parse() resolve it: a callable array as it is written, a string or a
 * `uses` entry with the controller and the namespace of its group put in front, and a
 * controller named alone as its `__invoke()`.
 */
final readonly class RouteActions
{
    /**
     * @param Expr|null $action the action argument of a route, such as
     *                          `[PostController::class, 'index']` or `'PostController@index'`
     *
     * @return ControllerMethod|null null for a closure, a route without an action, or an
     *                               action Nexus cannot read
     */
    public function resolve(?Expr $action, RouteGroup $group, ClassIndex $classes): ?ControllerMethod
    {
        if ($action instanceof Array_) {
            return $this->fromArray($action, $group, $classes);
        }

        $uses = $this->name($action);

        return $uses === null ? null : $this->controller($uses, $group, $classes);
    }

    /**
     * The controller method a resource route runs, which ResourceRegistrar names as
     * `controller@method` and the router resolves as any string action.
     */
    public function resourceMethod(string $controller, string $method, RouteGroup $group, ClassIndex $classes): ControllerMethod
    {
        return $this->controller("{$controller}@{$method}", $group, $classes);
    }

    private function fromArray(Array_ $action, RouteGroup $group, ClassIndex $classes): ?ControllerMethod
    {
        $uses = array_find($action->items, static fn(ArrayItem $item): bool => Ast::string($item->key) === 'uses');

        if ($uses !== null) {
            $name = $this->name($uses->value);

            return $name === null ? null : $this->controller($name, $group, $classes);
        }

        [$class, $method] = [$action->items[0] ?? null, $action->items[1] ?? null];

        if (count($action->items) !== 2 || $class === null || $method === null || $class->key !== null || $method->key !== null) {
            return null;
        }

        // A callable array names its class as it is: the router puts no group in front of it.
        $name = $this->name($class->value);
        $methodName = Ast::string($method->value);

        return $name === null || $methodName === null ? null : new ControllerMethod(ltrim($name, '\\'), $methodName);
    }

    /**
     * Mirrors Router::prependGroupController(), Router::prependGroupNamespace() and
     * RouteAction::makeInvokable(); a class the project declares stands for class_exists().
     */
    private function controller(string $uses, RouteGroup $group, ClassIndex $classes): ControllerMethod
    {
        if ($group->controller !== null && ! str_contains($uses, '@') && $classes->find($uses) === null) {
            $uses = "{$group->controller}@{$uses}";
        }

        if ($group->namespace !== null && ! str_starts_with($uses, '\\') && ! str_starts_with($uses, $group->namespace)) {
            $uses = "{$group->namespace}\\{$uses}";
        }

        [$class, $method] = array_pad(explode('@', $uses, 2), 2, '__invoke');

        return new ControllerMethod(ltrim($class, '\\'), $method);
    }

    /**
     * @return string|null a literal string or the class a `PostController::class` names
     */
    private function name(?Expr $expression): ?string
    {
        return Ast::string($expression) ?? Ast::className($expression);
    }
}
