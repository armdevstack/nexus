<?php

declare(strict_types=1);

namespace Nexus\Discovery\Action;

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\ModelUses;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\Authorizations;
use Nexus\Php\ReachedMethod;
use Override;

/**
 * Links each controller action of the project to the models its code uses, so that a change
 * to a model or its table can be traced to the routes it affects. A model the controller's own
 * code names is certain; one named by a service, repository or model method the action calls
 * is inferred. Runs after the model and route collectors, whose nodes it connects.
 */
final readonly class ActionCollector implements Collector
{
    /**
     * @param ModelUses $uses links an action to the models its code names
     * @param Authorizations $authorizations finds where the code of an action asks whether
     *                                       the user may
     */
    public function __construct(
        private ModelUses $uses,
        private Authorizations $authorizations,
    ) {}

    /**
     * The source of its diagnostics, such as the notice for an action whose method the
     * controller does not declare.
     */
    #[Override]
    public function name(): string
    {
        return 'actions';
    }

    /**
     * False: the code of each action is parsed, never run.
     */
    #[Override]
    public function runsProjectCode(): bool
    {
        return false;
    }

    /**
     * Adds a `uses` edge from each action of a project controller to every model its code
     * names, in the action itself or in the project methods it calls, a `writes` edge to each
     * it writes, and `authorizes`, where that code asks whether the user may; for a Livewire component
     * a route shows as a page, in the methods Livewire runs of it. An action whose method
     * neither the controller, a project parent nor a trait of theirs declares is reported
     * instead.
     */
    #[Override]
    public function collect(AnalysisContext $context): void
    {
        $diagnostics = $context->diagnostics->scope($this->name());
        $calls = $context->calls;

        foreach ($context->graph->nodes(NodeKind::Action) as $action) {
            $class = $action->attributes['class'] ?? null;
            $method = $action->attributes['method'] ?? null;

            if (($action->attributes['in_project'] ?? false) === true && is_string($class) && is_string($method)) {
                $this->addUses($action, $calls->reachAll($class, self::methodsRun($action, $method)), $context, $diagnostics);
            }
        }
    }

    /**
     * @return non-empty-list<string> the methods the route runs on the class: those its
     *                                `methods` name, as Livewire runs of a page, else the
     *                                method of the action
     */
    private static function methodsRun(Node $action, string $method): array
    {
        $methods = $action->attributes['methods'] ?? null;
        $named = is_array($methods) ? array_values(array_filter($methods, is_string(...))) : [];

        return $named === [] ? [$method] : $named;
    }

    /**
     * @param list<ReachedMethod> $reached
     */
    private function addUses(Node $action, array $reached, AnalysisContext $context, DiagnosticScope $diagnostics): void
    {
        if ($reached === []) {
            $diagnostics->notice(
                "{$action->label} is not declared in the class, its project parents or their traits (a package may declare it), so the models it uses are not read.",
                $action->location,
            );

            return;
        }

        $authorized = $this->authorizations->in($context->project, $context->classes, $reached);
        // The node again, now with where its code asks whether the user may; its edges stay.
        $context->graph->addNode(new Node(
            $action->id,
            $action->kind,
            $action->label,
            [...$action->attributes, 'authorizes' => $authorized === null ? null : (string) $authorized],
            $action->location,
        ));
        $this->uses->add($action, $reached, $context->graph, $context->classes, $context->calls);
    }
}
