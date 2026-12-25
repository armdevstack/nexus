<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\CommentRemover;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeTraverser;
use PhpParser\PrettyPrinter\Standard;

/**
 * Reads what a route file registers, as the router would register it, without running it:
 * each statement of the `Route` facade that routes to a controller method, inside the groups
 * around it, and every other statement as code Nexus does not read as routes.
 */
final readonly class RouteFileReader
{
    /**
     * The Router methods that register one route, with the position of their action argument.
     */
    private const array ROUTES = ['get' => 1, 'post' => 1, 'put' => 1, 'patch' => 1, 'delete' => 1, 'options' => 1, 'any' => 1, 'match' => 2, 'fallback' => 0];

    private Standard $printer;

    /**
     * @param RouteActions $actions tells which controller method an action runs
     * @param ResourceRoutes $resources tells which methods a resource registration routes to
     */
    public function __construct(
        private PhpFileParser $parser,
        private RouteActions $actions,
        private ResourceRoutes $resources,
    ) {
        $this->printer = new Standard();
    }

    /**
     * @param ClassIndex $classes the project classes, which stand for the controllers that
     *                            exist when the router asks
     *
     * @return RegisteredRoutes|null null for code that does not parse
     */
    public function read(string $code, ClassIndex $classes): ?RegisteredRoutes
    {
        try {
            $statements = new NodeTraverser(new CommentRemover())->traverse($this->parser->parseCode($code));
        } catch (UnparsableFile) {
            return null;
        }

        return $this->statements(array_filter($statements, static fn(Node $node): bool => $node instanceof Stmt), new RouteGroup(), $classes);
    }

    /**
     * @param array<Stmt> $statements
     */
    private function statements(array $statements, RouteGroup $group, ClassIndex $classes): RegisteredRoutes
    {
        $routes = new RegisteredRoutes();

        foreach ($statements as $statement) {
            $routes = $routes->plus($this->statement($statement, $group, $classes));
        }

        return $routes;
    }

    private function statement(Stmt $statement, RouteGroup $group, ClassIndex $classes): RegisteredRoutes
    {
        if ($statement instanceof Use_ || $statement instanceof GroupUse) {
            // The parser resolved every name the imports give, so an import alone changes nothing.
            return new RegisteredRoutes();
        }

        if ($statement instanceof Namespace_) {
            return $this->statements($statement->stmts, $group, $classes);
        }

        $definition = $group->definition($this->printer->prettyPrint([$statement]));
        $calls = $statement instanceof Expression ? $this->facadeCalls($statement->expr) : null;
        $registered = $calls === null ? null : $this->registered($calls, $group, $classes, $definition, $statement->getStartLine());

        return $registered ?? RegisteredRoutes::other($definition);
    }

    /**
     * @param non-empty-list<StaticCall|MethodCall> $calls the facade call, then the calls
     *                                                     chained on it
     * @param string $definition the code of the statement, as {@see RouteRegistration} holds it
     *
     * @return RegisteredRoutes|null null for a statement that registers something else, or
     *                               that Nexus cannot read
     */
    private function registered(array $calls, RouteGroup $group, ClassIndex $classes, string $definition, int $line): ?RegisteredRoutes
    {
        $at = array_find_key($calls, fn(StaticCall|MethodCall $call): bool => $this->registers(Ast::methodName($call)));

        if ($at === null) {
            return null;
        }

        $call = $calls[$at];
        $verb = strtolower(Ast::methodName($call) ?? '');

        if ($verb === 'group') {
            return $this->group($call, array_slice($calls, 0, $at), $group, $classes);
        }

        if ($this->setsGroup(array_slice($calls, 0, $at))) {
            // Only a group puts a namespace or a controller in front of an action.
            return null;
        }

        $chained = array_values(array_filter(array_slice($calls, $at + 1), static fn(StaticCall|MethodCall $call): bool => $call instanceof MethodCall));
        $actions = match ($verb) {
            'resource', 'apiresource' => $this->resource($call, $chained, $verb === 'apiresource', $group, $classes),
            'resources', 'apiresources' => $this->resourceList($call, $verb === 'apiresources', $group, $classes),
            default => $this->route($call, self::ROUTES[$verb], $group, $classes),
        };

        if ($actions === null || $actions === []) {
            return null;
        }

        return RegisteredRoutes::registered(array_map(
            static fn(ControllerMethod $action): RouteRegistration => new RouteRegistration($action, $definition, $line),
            $actions,
        ));
    }

    /**
     * @param list<StaticCall|MethodCall> $attributes the calls before the registering one
     */
    private function setsGroup(array $attributes): bool
    {
        return array_any($attributes, static fn(StaticCall|MethodCall $call): bool => in_array(strtolower(Ast::methodName($call) ?? ''), ['namespace', 'controller'], true));
    }

    private function registers(?string $method): bool
    {
        $method = strtolower($method ?? '');

        return isset(self::ROUTES[$method]) || in_array($method, ['group', 'resource', 'apiresource', 'resources', 'apiresources'], true);
    }

    /**
     * @param int $position where the route takes its action
     *
     * @return list<ControllerMethod>|null
     */
    private function route(StaticCall|MethodCall $call, int $position, RouteGroup $group, ClassIndex $classes): ?array
    {
        $action = $this->actions->resolve(Ast::argument($call, $position, 'action'), $group, $classes);

        return $action === null ? null : [$action];
    }

    /**
     * @param list<MethodCall> $chained the calls chained on the registration
     *
     * @return list<ControllerMethod>|null
     */
    private function resource(StaticCall|MethodCall $call, array $chained, bool $api, RouteGroup $group, ClassIndex $classes): ?array
    {
        $controller = $this->name(Ast::argument($call, 1, 'controller'));
        $methods = $this->resources->methods($api, Ast::argument($call, 2, 'options'), $chained);

        return $controller === null || $methods === null ? null : $this->resourceActions($controller, $methods, $group, $classes);
    }

    /**
     * @return list<ControllerMethod>|null
     */
    private function resourceList(StaticCall|MethodCall $call, bool $api, RouteGroup $group, ClassIndex $classes): ?array
    {
        $resources = Ast::argument($call, 0, 'resources');
        $methods = $this->resources->methods($api, Ast::argument($call, 1, 'options'), []);

        if (! $resources instanceof Array_ || $methods === null) {
            return null;
        }

        $actions = [];

        foreach ($resources->items as $item) {
            $controller = $this->name($item->value);

            if ($controller === null) {
                return null;
            }

            $actions = [...$actions, ...$this->resourceActions($controller, $methods, $group, $classes)];
        }

        return $actions;
    }

    /**
     * @param list<string> $methods
     *
     * @return list<ControllerMethod>
     */
    private function resourceActions(string $controller, array $methods, RouteGroup $group, ClassIndex $classes): array
    {
        return array_map(fn(string $method): ControllerMethod => $this->actions->resourceMethod($controller, $method, $group, $classes), $methods);
    }

    /**
     * Router::group() takes the attributes and then the routes; a group opened by chained
     * attributes, as in `Route::prefix('admin')->group(...)`, takes the routes alone.
     *
     * @param list<StaticCall|MethodCall> $attributes the calls before the group, which set
     *                                                its attributes
     */
    private function group(StaticCall|MethodCall $call, array $attributes, RouteGroup $group, ClassIndex $classes): ?RegisteredRoutes
    {
        $array = $call instanceof StaticCall ? Ast::argument($call, 0, 'attributes') : null;
        $routes = $call instanceof StaticCall ? Ast::argument($call, 1, 'routes') : Ast::argument($call, 0, 'callback');
        $inner = $array === null ? $this->chainedGroup($call, $attributes, $group) : $this->arrayGroup($array, $group);

        return match (true) {
            $inner === null => null,
            $routes instanceof Closure => $this->statements($routes->stmts, $inner, $classes),
            $routes instanceof ArrowFunction => $this->statement(new Expression($routes->expr, $routes->getAttributes()), $inner, $classes),
            default => null,
        };
    }

    private function arrayGroup(Expr $attributes, RouteGroup $group): ?RouteGroup
    {
        if (! $attributes instanceof Array_) {
            return null;
        }

        $read = [];

        foreach (['namespace', 'controller'] as $key) {
            $item = array_find($attributes->items, static fn(ArrayItem $item): bool => Ast::string($item->key) === $key);
            $read[$key] = $item === null ? null : $this->name($item->value);

            if ($item !== null && $read[$key] === null) {
                return null;
            }
        }

        return $group->within($read['namespace'], $read['controller'], $this->printer->prettyPrintExpr($attributes));
    }

    /**
     * @param list<StaticCall|MethodCall> $attributes
     */
    private function chainedGroup(StaticCall|MethodCall $call, array $attributes, RouteGroup $group): ?RouteGroup
    {
        $read = ['namespace' => null, 'controller' => null];

        foreach ($attributes as $attribute) {
            $name = strtolower(Ast::methodName($attribute) ?? '');

            if (array_key_exists($name, $read)) {
                $read[$name] = $this->name(Ast::argument($attribute, 0, $name));

                if ($read[$name] === null) {
                    return null;
                }
            }
        }

        $header = $call instanceof MethodCall ? $this->printer->prettyPrintExpr($call->var) : '';

        return $group->within($read['namespace'], $read['controller'], $header);
    }

    /**
     * @return non-empty-list<StaticCall|MethodCall>|null the call on the `Route` facade a
     *                                                    statement starts with, then the calls
     *                                                    chained on it; null for any other
     *                                                    statement
     */
    private function facadeCalls(Expr $expression): ?array
    {
        $calls = [];

        while ($expression instanceof MethodCall) {
            array_unshift($calls, $expression);
            $expression = $expression->var;
        }

        if (! $expression instanceof StaticCall || ! $expression->class instanceof Name) {
            return null;
        }

        $facade = strtolower($expression->class->toString());

        return $facade === 'route' || $facade === 'illuminate\support\facades\route' ? [$expression, ...$calls] : null;
    }

    /**
     * @return string|null a literal string or the class a `PostController::class` names
     */
    private function name(?Expr $expression): ?string
    {
        return Ast::string($expression) ?? Ast::className($expression);
    }
}
