<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ContainerRequests;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\PropertyItem;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * How code reaches Laravel's event dispatcher: the `Event` facade, the service container
 * asked for `events` or for the dispatcher's class, a parameter, a variable or a property
 * typed as the dispatcher or given it, and the first parameter of a subscriber's
 * `subscribe()`, which the dispatcher passes itself.
 */
final readonly class EventDispatcher
{
    /**
     * The `Event` facade, lowercase.
     */
    public const string FACADE = 'illuminate\support\facades\event';

    /**
     * The alias the application gives the `Event` facade, lowercase.
     */
    public const string ALIAS = 'event';

    /**
     * The names the `Event` facade is written by once resolved, lowercase.
     */
    private const array FACADES = [self::FACADE, self::ALIAS];

    /**
     * The names the service container gives the dispatcher for, and the types it is declared
     * by, lowercase.
     */
    private const array NAMES = ['events', 'illuminate\contracts\events\dispatcher', 'illuminate\events\dispatcher'];

    /**
     * The method of a subscriber the dispatcher calls with itself.
     */
    private const string SUBSCRIBE = 'subscribe';

    private const string THIS = 'this';

    /**
     * @param ContainerRequests $requests tells what an expression asks the service container for
     */
    public function __construct(
        private ContainerRequests $requests,
    ) {}

    /**
     * @param ClassLike $declaration its names resolved
     * @param string $method the method of the dispatcher, lowercase, such as `listen`
     *
     * @return list<MethodCall|StaticCall> the calls of the method the declaration makes on the
     *                                     dispatcher, in source order
     */
    public function callsIn(ClassLike $declaration, string $method): array
    {
        $properties = $this->properties($declaration);
        $calls = [];

        foreach ($declaration->getMethods() as $classMethod) {
            $variables = $this->variables($classMethod, $properties);
            $onDispatcher = fn(MethodCall|StaticCall $call): bool => $this->isOnDispatcher($call, $variables, $properties);
            array_push($calls, ...array_filter($this->callsOf($classMethod, $method), $onDispatcher));
        }

        return $calls;
    }

    /**
     * @return list<MethodCall|StaticCall> the calls of the method the code makes on any object
     */
    private function callsOf(ClassMethod $code, string $method): array
    {
        $calls = new NodeFinder()->find(
            [$code],
            static fn(Node $node): bool => ($node instanceof MethodCall || $node instanceof StaticCall) && strtolower(Ast::methodName($node) ?? '') === $method,
        );

        return array_values(array_filter($calls, static fn(Node $call): bool => $call instanceof MethodCall || $call instanceof StaticCall));
    }

    /**
     * @param list<string> $variables
     * @param list<string> $properties
     */
    private function isOnDispatcher(MethodCall|StaticCall $call, array $variables, array $properties): bool
    {
        return $call instanceof StaticCall
            ? $call->class instanceof Name && in_array($call->class->toLowerString(), self::FACADES, true)
            : $this->gives($call->var, $variables, $properties);
    }

    /**
     * Whether the expression gives the dispatcher: the container asked for it, a variable
     * known to hold it, or a property of `$this` known to.
     *
     * @param list<string> $variables
     * @param list<string> $properties
     */
    private function gives(Expr $expression, array $variables, array $properties): bool
    {
        $requested = $this->requests->requested($expression);

        return match (true) {
            $requested !== null => in_array(strtolower($requested), self::NAMES, true),
            $expression instanceof Variable => is_string($expression->name) && in_array($expression->name, $variables, true),
            $expression instanceof PropertyFetch => $expression->var instanceof Variable && $expression->var->name === self::THIS
                && $expression->name instanceof Identifier && in_array($expression->name->toString(), $properties, true),
            default => false,
        };
    }

    /**
     * @param list<string> $properties
     *
     * @return list<string> the variables of the method that hold the dispatcher: its
     *                      parameters and those of its closures typed as the dispatcher, the
     *                      first parameter of `subscribe()`, and those assigned it
     */
    private function variables(ClassMethod $method, array $properties): array
    {
        $finder = new NodeFinder();
        $typed = array_filter($finder->findInstanceOf([$method], Param::class), self::isDispatcherParam(...));
        $subscribed = $method->name->toLowerString() === self::SUBSCRIBE && $method->params !== [] ? [$method->params[0]] : [];
        $named = array_map(self::paramName(...), [...$typed, ...$subscribed]);
        $variables = array_values(array_filter($named, static fn(?string $name): bool => $name !== null));

        foreach ($finder->findInstanceOf([$method], Assign::class) as $assign) {
            if ($assign->var instanceof Variable && is_string($assign->var->name) && $this->gives($assign->expr, $variables, $properties)) {
                $variables[] = $assign->var->name;
            }
        }

        return array_values(array_unique($variables));
    }

    /**
     * @return list<string> the properties of the declaration typed as the dispatcher, promoted
     *                      constructor parameters included
     */
    private function properties(ClassLike $declaration): array
    {
        $properties = [];

        foreach ($declaration->getProperties() as $property) {
            if (self::isDispatcherType($property->type)) {
                array_push($properties, ...array_map(static fn(PropertyItem $item): string => $item->name->toString(), $property->props));
            }
        }

        $promoted = array_filter($declaration->getMethod('__construct')->params ?? [], static fn(Param $param): bool => $param->flags !== 0 && self::isDispatcherParam($param));

        return [...$properties, ...array_filter(array_map(self::paramName(...), array_values($promoted)), static fn(?string $name): bool => $name !== null)];
    }

    private static function isDispatcherParam(Param $param): bool
    {
        return self::isDispatcherType($param->type);
    }

    private static function isDispatcherType(?Node $type): bool
    {
        return array_intersect(array_map(strtolower(...), Ast::typeNames($type)), self::NAMES) !== [];
    }

    private static function paramName(Param $param): ?string
    {
        return $param->var instanceof Variable && is_string($param->var->name) ? $param->var->name : null;
    }
}
