<?php

declare(strict_types=1);

namespace Nexus\Discovery\Route;

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Graph\Confidence;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\HandlerMethods;
use Override;

/**
 * Adds the routes the application registers to the graph, each linked to the controller
 * action that handles it, or to the Livewire component it shows as a page. The routes come
 * from the application itself, not from its route files, so collecting them boots the
 * project.
 */
final readonly class RouteCollector implements Collector
{
    /**
     * @param RouteSource $source where the registered routes come from
     * @param HandlerMethods $handlers tells the methods Livewire runs of a page
     */
    public function __construct(
        private RouteSource $source,
        private HandlerMethods $handlers,
    ) {}

    /**
     * The source of its diagnostics, such as the warning when artisan cannot list the routes.
     */
    #[Override]
    public function name(): string
    {
        return 'routes';
    }

    /**
     * True: the routes are listed by artisan, which boots the application.
     */
    #[Override]
    public function runsProjectCode(): bool
    {
        return true;
    }

    /**
     * Adds a node for each route and a `routes_to` edge to the controller action that handles
     * it, adding the action the first time a route names it, with the methods Livewire runs of
     * a component the route shows as a page. A closure route has no action, and an entry
     * without a method, URI or action is reported and skipped.
     *
     * @throws \Nexus\Analysis\CollectorFailed when the routes cannot be read at all
     */
    #[Override]
    public function collect(AnalysisContext $context): void
    {
        $diagnostics = $context->diagnostics->scope($this->name());

        foreach ($this->source->entries($context->project) as $entry) {
            $route = is_array($entry) ? RouteEntry::fromArray($entry) : null;

            if ($route === null) {
                $diagnostics->notice('Skipped a route:list entry without a method, uri or action.');

                continue;
            }

            $this->addRoute($route, $context);
        }
    }

    private function addRoute(RouteEntry $route, AnalysisContext $context): void
    {
        $routeId = $route->id();
        $context->graph->addNode(new Node($routeId, NodeKind::Route, $route->label(), [
            'name' => $route->name,
            'methods' => $route->methods,
            'middleware' => $route->middleware,
            'action' => $route->action,
        ]));

        $class = $route->controllerClass();

        if ($class === null) {
            return;
        }

        $method = $route->controllerMethod();
        $actionId = NodeId::action($class, $method);

        if (! $context->graph->hasNode($actionId)) {
            $classInfo = $context->classes->find($class);
            $page = $this->handlers->forLivewirePage($class, $method, $context->classes);
            $context->graph->addNode(new Node(
                $actionId,
                NodeKind::Action,
                "{$class}@{$method}",
                ['class' => $class, 'method' => $method, ...$page === [] ? [] : ['methods' => $page], 'in_project' => $classInfo !== null],
                $context->classes->composedMethod($class, $method)?->location() ?? $classInfo?->location,
            ));
        }

        $context->graph->addEdge(new Edge($routeId, $actionId, EdgeKind::RoutesTo, Confidence::Certain));
    }
}
