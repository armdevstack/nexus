<?php

declare(strict_types=1);

namespace Nexus\Rules;

use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\MiddlewareNames;

/**
 * Holds the routes of a graph against the rules of the project: a route a rule is about must
 * have the middleware the rule requires, each middleware known by every name it goes by.
 */
final readonly class RuleChecker
{
    /**
     * @param list<Rule> $rules
     * @param MiddlewareNames $names the names each middleware of a route goes by, its aliases
     *                               among them
     *
     * @return RulesResult the routes that break a rule, and a note for each thing that kept a
     *                     rule from holding every route: a model it names that the project
     *                     does not have, routes whose code Nexus does not read, of which it
     *                     cannot tell what they write, nor whether they ask in their code
     *                     whether the user may, and aliases of middleware it cannot read
     */
    public function check(Graph $graph, array $rules, MiddlewareNames $names): RulesResult
    {
        $routes = $graph->nodes(NodeKind::Route);
        $violations = [];
        $notes = [];

        foreach ($rules as $rule) {
            $unread = 0;
            $untold = 0;

            foreach ($routes as $route) {
                $action = $this->action($graph, $route);
                $middleware = $this->middleware($route, $names);
                $violation = $this->violation($graph, $rule, $route, $middleware, $action);
                $isAbout = $action === null && $this->isAbout($rule->routes, $route, $middleware);
                $unread += $isAbout && $rule->routes->asksOfCode() ? 1 : 0;
                $untold += $isAbout && ! $rule->routes->asksOfCode() && $rule->authorization && ! $rule->hasCan($middleware) ? 1 : 0;

                if ($violation !== null) {
                    $violations[] = $violation;
                }
            }

            array_push($notes, ...$this->notes($graph, $rule, $unread, $untold));
        }

        return new RulesResult($rules, $violations, count($routes), [...$notes, ...self::aliasNotes($rules, $names)]);
    }

    /**
     * @return list<string> every name each middleware of the route goes by
     */
    private function middleware(Node $route, MiddlewareNames $names): array
    {
        return array_values(array_unique(array_merge(...array_map($names->of(...), $this->texts($route, 'middleware')))));
    }

    /**
     * The action that handles the route, when it is a method of the project, whose code Nexus
     * reads: a closure has none, and the controller of a package is not read.
     */
    private function action(Graph $graph, Node $route): ?Node
    {
        $edge = $graph->edgesFrom($route->id, EdgeKind::RoutesTo)[0] ?? null;
        $action = $edge === null ? null : $graph->node($edge->target);

        return ($action?->attributes['in_project'] ?? true) === false ? null : $action;
    }

    /**
     * @param list<string> $middleware every name each middleware of the route goes by
     */
    private function violation(Graph $graph, Rule $rule, Node $route, array $middleware, ?Node $action): ?Violation
    {
        if (! $this->isAbout($rule->routes, $route, $middleware)) {
            return null;
        }

        $because = $rule->routes->asksOfCode() ? $this->edge($graph, $rule->routes, $action) : null;
        // A route whose code Nexus does not read may ask there whether the user may.
        $authorizes = $action === null || ($action->attributes['authorizes'] ?? null) !== null;
        $missing = $rule->routes->asksOfCode() && $because === null ? [] : $rule->missing($middleware, $authorizes);

        return $missing === [] ? null : new Violation($rule, $route, $action, $missing, $because);
    }

    /**
     * Whether the route is one the selector is about, by what the route itself says: its URI,
     * its methods and its middleware.
     *
     * @param list<string> $middleware every name each middleware of the route goes by
     */
    private function isAbout(RouteSelector $selector, Node $route, array $middleware): bool
    {
        $uri = ltrim((string) preg_replace('/^\S+\s+/', '', $route->label), '/');

        return ($selector->uris === [] || array_any($selector->uris, static fn(Pattern $pattern): bool => $pattern->matches($uri) || $pattern->matches("/{$uri}")))
            && ($selector->methods === [] || array_intersect($selector->methods, $this->texts($route, 'methods')) !== [])
            && array_all($selector->middleware, static fn(Pattern $pattern): bool => $pattern->matchesAny($middleware));
    }

    /**
     * The first edge from the action to a model the selector names: one it writes, else one it
     * uses.
     */
    private function edge(Graph $graph, RouteSelector $selector, ?Node $action): ?Edge
    {
        if ($action === null) {
            return null;
        }

        return $this->named($graph, $action, $selector->writes, EdgeKind::Writes) ?? $this->named($graph, $action, $selector->uses, EdgeKind::Uses);
    }

    /**
     * @param list<string> $names models, each by its class or its table
     *
     * @return Edge|null the first edge of the kind from the action to one of the models
     */
    private function named(Graph $graph, Node $action, array $names, EdgeKind $kind): ?Edge
    {
        return array_find(
            $graph->edgesFrom($action->id, $kind),
            fn(Edge $edge): bool => array_any($names, fn(string $name): bool => $this->names($graph, $name, $edge->target)),
        );
    }

    /**
     * Whether the name is that of the model: its class, in any case, or its table.
     */
    private function names(Graph $graph, string $name, NodeId $model): bool
    {
        $table = $graph->edgesFrom($model, EdgeKind::MapsTo)[0] ?? null;

        return strcasecmp("model:{$name}", $model->value) === 0 || $table?->target->value === "table:{$name}";
    }

    /**
     * @return list<string> the middleware or the methods of a route
     */
    private function texts(Node $route, string $attribute): array
    {
        $values = $route->attributes[$attribute] ?? [];

        return is_array($values) ? $values : [];
    }

    /**
     * @return list<string>
     */
    private function notes(Graph $graph, Rule $rule, int $unread, int $untold): array
    {
        $models = $graph->nodes(NodeKind::Model);
        $unknown = array_values(array_filter(
            [...$rule->routes->writes, ...$rule->routes->uses],
            fn(string $name): bool => ! array_any($models, fn(Node $model): bool => $this->names($graph, $name, $model->id)),
        ));
        $notes = array_map(static fn(string $name): string => "The rule {$rule->name} names {$name}, which is no model and no table of a model of the project, so no route matches it.", $unknown);

        $routes = static fn(int $count): string => "{$count} " . ($count === 1 ? 'route whose action is' : 'routes whose actions are') . ' a closure or outside the project';
        $notes = $unread === 0 ? $notes : [...$notes, "The rule {$rule->name} asks what the code of a route writes or uses, which Nexus cannot tell of {$routes($unread)}."];

        return $untold === 0 ? $notes : [...$notes, "The rule {$rule->name} requires authorization, which {$routes($untold)} may ask for in code Nexus does not read."];
    }

    /**
     * @param list<Rule> $rules
     *
     * @return list<string> a note on the aliases Nexus does not know, when a rule names a
     *                      middleware or asks for a `can` one: those Laravel gives, when the
     *                      project installed no framework to read them from, and those given
     *                      in a way Nexus cannot read
     */
    private static function aliasNotes(array $rules, MiddlewareNames $names): array
    {
        if (! array_any($rules, static fn(Rule $rule): bool => $rule->namesMiddleware())) {
            return [];
        }

        $notes = $names->knowsFramework ? [] : ['Nexus found no vendor/laravel/framework to read the aliases Laravel gives its middleware from, so a rule that names one by such an alias, as auth or can:*, matches it only on a route that names it so; run composer install in the project first.'];
        $places = implode(', ', array_map(static fn(SourceLocation $location): string => "{$location->file}:{$location->line}", $names->unread));

        return $names->unread === [] ? $notes : [...$notes, "Nexus cannot read the aliases of middleware given at {$places}, so a rule that names a middleware by one of them may not match it."];
    }
}
