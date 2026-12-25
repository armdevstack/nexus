<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Confidence;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\RequestLifecycle;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ReachedMethod;

/**
 * Follows a change set through the graph: a changed migration to its tables, a table to its
 * models, a changed model, or an enum or cast class it casts to, to the model, the actions,
 * jobs and listeners that use it and the resources that wrap it, changed code, config and
 * views to the actions, jobs, listeners and resources that run, read or render them, code a
 * component runs to those that render the views that use the component, and an action to its
 * routes.
 */
final readonly class Propagator
{
    /**
     * @param RequestLifecycle $lifecycle the code Laravel runs around an action, whose changes
     *                                    reach the action too
     */
    public function __construct(
        private RequestLifecycle $lifecycle,
    ) {}

    /**
     * @param ProjectFacts $facts the calls, the casts, the config reads, the views, the
     *                           components and the calls of the views of the project
     *
     * @return list<Affected> by kind, then by id
     */
    public function propagate(ChangeSet $changes, Graph $graph, ClassIndex $classes, ProjectFacts $facts): array
    {
        $affected = new AffectedNodes();
        $code = new CodeChanges($changes->code);

        $this->changedNodes($changes, $graph, $affected);
        $this->changedModels($code, $graph, $classes, $affected);
        $this->changedCasts($code, $classes, $facts->casted, $affected);
        $this->entriesRunningChangedCode($code, $graph, $facts->calls, $classes, $affected);
        $this->entriesReadingChangedConfig($changes->config, $graph, $facts, $affected);
        $this->entriesRenderingChangedViews($this->renderingChanges($changes, $code, $classes, $facts), $graph, $facts, $affected);

        $this->spread($graph, $affected, NodeKind::Migration, [EdgeKind::Creates, EdgeKind::Alters], towardsTarget: true);
        $this->spread($graph, $affected, NodeKind::Table, [EdgeKind::MapsTo], towardsTarget: false);
        // A changed model may or may not change what an action, a job or a listener that uses
        // it does, or the JSON a resource that wraps it makes.
        $this->spread($graph, $affected, NodeKind::Model, [EdgeKind::Uses, EdgeKind::Wraps], towardsTarget: false, cap: Confidence::Inferred);
        $this->spread($graph, $affected, NodeKind::Action, [EdgeKind::RoutesTo], towardsTarget: false);

        return $affected->all();
    }

    private function changedNodes(ChangeSet $changes, Graph $graph, AffectedNodes $affected): void
    {
        foreach ($changes->nodes as $change) {
            $node = $graph->node($change->node);

            if ($node !== null) {
                $affected->add(new Affected($node, Confidence::Certain, [$node->id->value], $change->location));
            }
        }
    }

    /**
     * A model is affected by any change in its class, and by a change in a trait, a parent or
     * an interface of the project that it takes members from: in the body, such as `$casts` or
     * `$connection`, or in a method it does not override, such as `casts()`, `booted()` or a
     * trait's `bootHasSlug()`.
     */
    private function changedModels(CodeChanges $code, Graph $graph, ClassIndex $classes, AffectedNodes $affected): void
    {
        foreach ($code->changes as $change) {
            $model = $graph->node(NodeId::model($change->class));

            if ($model !== null) {
                $affected->add(new Affected($model, Confidence::Certain, [$change->id(), $model->id->value], $change->location));
            }
        }

        if ($code->isEmpty()) {
            return;
        }

        foreach ($graph->nodes(NodeKind::Model) as $model) {
            $this->affectModels([$model], $this->runChanges($code, $classes, $model->label, array_slice($classes->declarationsOf($model->label), 1)), $affected);
        }
    }

    /**
     * A model is affected by a change in an enum or a cast class its casts name, and in what
     * they take members from: Eloquent runs the cast whenever it reads or writes the attribute,
     * through `$order->status`, `toArray()` or a query, which no call in an action shows. A
     * model whose casts Nexus cannot all read is affected by a change in any of them.
     */
    private function changedCasts(CodeChanges $code, ClassIndex $classes, CastedModels $casted, AffectedNodes $affected): void
    {
        if ($code->isEmpty()) {
            return;
        }

        foreach ($casted->byClass as $class => $models) {
            $this->affectModels($models, $this->runChanges($code, $classes, $class, $classes->declarationsOf($class)), $affected);
        }

        foreach ($casted->castable as $class) {
            $this->affectModels($casted->unread, $this->runChanges($code, $classes, $class, $classes->declarationsOf($class)), $affected);
        }
    }

    /**
     * @param list<ClassInfo> $declarations declarations of the project the class takes members
     *                                      from
     *
     * @return list<CodeChange> the changes in them, in their order: a changed method counts
     *                          where PHP runs it for the class, under its own name or one an
     *                          `as` gives it
     */
    private function runChanges(CodeChanges $code, ClassIndex $classes, string $class, array $declarations): array
    {
        $changes = [];

        foreach ($declarations as $declaration) {
            foreach ($code->inClass($declaration->name) as $change) {
                if ($change->method === null || $classes->runsMethod($class, $declaration->name, $change->method)) {
                    $changes[] = $change;
                }
            }
        }

        return $changes;
    }

    /**
     * @param list<Node> $models
     * @param list<CodeChange> $changes changes each model takes in, inferred
     */
    private function affectModels(array $models, array $changes, AffectedNodes $affected): void
    {
        foreach ($models as $model) {
            foreach ($changes as $change) {
                $affected->add(new Affected($model, Confidence::Inferred, [$change->id(), $model->id->value], $change->location));
            }
        }
    }

    /**
     * An action, a job, a listener or a resource is affected by a change in a method it
     * reaches, certain when it is a method Laravel calls on it; by a change in the body of a
     * class or an enum that a reached method runs on or names, as `new`, class constants and
     * enum cases do, or of an interface it names, or in a trait, a parent or an interface of
     * the project they take members from; and an action by a change in the code Laravel runs
     * around it.
     */
    private function entriesRunningChangedCode(CodeChanges $code, Graph $graph, CallGraph $calls, ClassIndex $classes, AffectedNodes $affected): void
    {
        if ($code->isEmpty()) {
            return;
        }

        foreach ($this->entries($graph) as $entry) {
            $reached = $calls->reachAll($entry->class, $entry->methods);

            foreach ($reached as $one) {
                $change = $code->method($one->method->key());

                if ($change !== null) {
                    $affected->add(new Affected($entry->node, $one->hops === 0 ? Confidence::Certain : Confidence::Inferred, [$change->id(), $entry->node->id->value], $change->location));
                }

                // A model the code names is left to the graph, which shows the model on the path.
                foreach ($code->bodiesRunBy($one, $classes, static fn(string $class): bool => $graph->node(NodeId::model($class)) === null) as $body) {
                    $affected->add(new Affected($entry->node, Confidence::Inferred, [$body->id(), $entry->node->id->value], $body->location));
                }
            }

            foreach ($entry->node->kind === NodeKind::Action ? $this->aroundAction($entry->class, $reached, $code, $classes) : [] as $change) {
                $affected->add(new Affected($entry->node, Confidence::Inferred, [$change->id(), $entry->node->id->value], $change->location));
            }
        }
    }

    /**
     * A changed config value reaches every action, job, listener and resource whose call
     * graph reaches a method that reads it: `certain` when a method Laravel calls on it reads
     * a written key that holds the value, `inferred` through another method, for a key built
     * at runtime, or for a change to a whole file that may leave the value read as it was.
     *
     * @param list<ConfigChange> $changes
     */
    private function entriesReadingChangedConfig(array $changes, Graph $graph, ProjectFacts $facts, AffectedNodes $affected): void
    {
        if ($changes === []) {
            return;
        }

        foreach ($this->entries($graph) as $entry) {
            foreach ($facts->calls->reachAll($entry->class, $entry->methods) as $one) {
                $this->readChanges($entry->node, $one, $changes, $facts->config, $affected);
            }
        }
    }

    /**
     * @param list<ConfigChange> $changes
     */
    private function readChanges(Node $entry, ReachedMethod $one, array $changes, ConfigReaders $readers, AffectedNodes $affected): void
    {
        $reader = $readers->of($one->method->key());

        if ($reader === null) {
            return;
        }

        foreach ($changes as $change) {
            $read = $reader->readOf($change);

            if ($read !== null) {
                $confidence = $one->hops === 0 && $read->holds($change->key) ? Confidence::Certain : Confidence::Inferred;
                $affected->add(new Affected($entry, $confidence, [$change->id(), $entry->id->value], $change->location));
            }
        }
    }

    /**
     * @return list<RenderingChange> each changed view, each view that uses a component class
     *                               whose rendering runs changed code, and each view whose PHP
     *                               calls a method that runs it, once for each such change
     */
    private function renderingChanges(ChangeSet $changes, CodeChanges $code, ClassIndex $classes, ProjectFacts $facts): array
    {
        $components = $code->isEmpty() ? [] : $facts->components->changedBy($code, $classes);
        $calls = $code->isEmpty() ? [] : $facts->viewCalls->changedBy($code, $classes);

        return [...array_map($facts->views->changeOf(...), $changes->views), ...$facts->views->componentChanges($components), ...$facts->views->callChanges($calls)];
    }

    /**
     * A change in how a view renders reaches every action, job, listener and resource whose
     * call graph reaches a method that renders the view, itself or through the views that include it,
     * extend it or use it as a component: `certain` when the file of the view changed and a
     * method Laravel calls on the entry names it and no other, `inferred` through another
     * method or another view, for a name built at runtime, for a choice between views, or for
     * code a component of the view runs, which may not change what the view shows.
     *
     * @param list<RenderingChange> $changes
     */
    private function entriesRenderingChangedViews(array $changes, Graph $graph, ProjectFacts $facts, AffectedNodes $affected): void
    {
        if ($changes === []) {
            return;
        }

        foreach ($this->entries($graph) as $entry) {
            foreach ($facts->calls->reachAll($entry->class, $entry->methods) as $one) {
                $this->renderChanges($entry->node, $one, $changes, $facts->views->renderers, $affected);
            }
        }
    }

    /**
     * @param list<RenderingChange> $changes
     */
    private function renderChanges(Node $entry, ReachedMethod $one, array $changes, ViewRenderers $renderers, AffectedNodes $affected): void
    {
        $renderer = $renderers->of($one->method->key());

        if ($renderer === null) {
            return;
        }

        foreach ($changes as $change) {
            $nearest = $renderer->nearest($change->rendering);

            if ($nearest !== null) {
                [$render, $chain] = $nearest;
                $confidence = $one->hops === 0 && $change->cause === [] && count($chain) === 1 && $render->names($change->view) ? Confidence::Certain : Confidence::Inferred;
                $affected->add(new Affected($entry, $confidence, [...$change->cause, ...array_map(ViewChange::idOf(...), $chain), $entry->id->value], $change->location));
            }
        }
    }

    /**
     * @return list<EntryPoint> each action, job, listener and resource of the graph that runs
     *                          code of the project
     */
    private function entries(Graph $graph): array
    {
        $kinds = array_filter(NodeKind::cases(), static fn(NodeKind $kind): bool => $kind->isEntry());
        $nodes = array_merge(...array_map($graph->nodes(...), array_values($kinds)));

        return array_values(array_filter(array_map(EntryPoint::of(...), $nodes)));
    }

    /**
     * @param list<ReachedMethod> $reached the action first
     *
     * @return list<CodeChange> the changes in the controller methods the router runs for every
     *                          action, and in the form requests the action takes, with their
     *                          traits, parents and interfaces
     */
    private function aroundAction(string $controller, array $reached, CodeChanges $code, ClassIndex $classes): array
    {
        $changes = [];

        foreach ($this->lifecycle->controllerMethods() as $method) {
            $composed = $classes->composedMethod($controller, $method);
            $change = $composed === null ? null : $code->method(strtolower("{$composed->part->name}::{$composed->name}"));

            if ($change !== null) {
                $changes[] = $change;
            }
        }

        $types = array_merge(...array_values($reached[0]->method->variableTypes ?? []));

        foreach (array_unique($types) as $type) {
            if (! $this->lifecycle->isFormRequest($classes, $type)) {
                continue;
            }

            foreach ($classes->declarationsOf($type) as $class) {
                array_push($changes, ...$code->inClass($class->name));
            }
        }

        return $changes;
    }

    /**
     * Carries each affected node of a kind along its relations of the given kinds.
     *
     * @param list<EdgeKind> $kinds
     * @param bool $towardsTarget whether the change moves from the source of a relation to its
     *                            target (a migration to the table it creates) or back (a table to
     *                            the model that maps to it)
     * @param Confidence $cap the most the step can be worth, whatever the relation's confidence
     */
    private function spread(Graph $graph, AffectedNodes $affected, NodeKind $from, array $kinds, bool $towardsTarget, Confidence $cap = Confidence::Certain): void
    {
        $edges = [];

        foreach ($kinds as $kind) {
            foreach ($graph->edges($kind) as $edge) {
                $edges[($towardsTarget ? $edge->source : $edge->target)->value][] = $edge;
            }
        }

        foreach ($affected->ofKind($from) as $start) {
            foreach ($edges[$start->node->id->value] ?? [] as $edge) {
                $next = $graph->node($towardsTarget ? $edge->target : $edge->source);

                if ($next instanceof Node) {
                    $affected->add($start->then($next, $edge->confidence->and($cap)));
                }
            }
        }
    }
}
