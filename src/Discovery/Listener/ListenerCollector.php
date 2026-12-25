<?php

declare(strict_types=1);

namespace Nexus\Discovery\Listener;

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Discovery\ModelUses;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\EventListener;
use Nexus\Laravel\HandlerMethods;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Override;

/**
 * Adds the listeners of the events of the project to the graph, the methods of the observers
 * of its models among them, each linked to the models its code uses, so that a change can be
 * traced to what runs when an event fires, which no route shows. A listener named by an
 * interface or an abstract class is each class the service container may build for it. A listener outside the project, a closure, and one Nexus cannot
 * read are left out; one whose method may come from outside the project is noted. Runs after
 * the model collector, whose nodes it connects.
 */
final readonly class ListenerCollector implements Collector
{
    /**
     * @param HandlerMethods $handlers tells the methods Laravel runs for a listener
     * @param ModelUses $uses links a listener to the models its code names
     */
    public function __construct(
        private HandlerMethods $handlers,
        private ModelUses $uses,
    ) {}

    /**
     * The source of its diagnostics, such as the notice for a listener without the method it
     * is registered with.
     */
    #[Override]
    public function name(): string
    {
        return 'listeners';
    }

    /**
     * False: the code of each listener is parsed, never run.
     */
    #[Override]
    public function runsProjectCode(): bool
    {
        return false;
    }

    /**
     * Adds a `listener` node for each method of a project class that listens to events, with
     * the events and the methods Laravel runs for it, and a `uses` edge to every model their
     * code names, certain in those methods themselves. A listener whose class has neither the
     * method it is registered with nor `__invoke()` is noted instead.
     */
    #[Override]
    public function collect(AnalysisContext $context): void
    {
        $diagnostics = $context->diagnostics->scope($this->name());
        $calls = $context->calls;
        $found = [];
        $events = [];

        foreach ($context->events->allListeners() as $listener) {
            foreach ($this->built($listener, $context, $diagnostics) as $built) {
                $found[$built->key()] ??= $built;
                $events[$built->key()][] = (string) $listener->event;
            }
        }

        foreach ($found as $key => $built) {
            $this->addListener($built, array_values(array_unique($events[$key])), $calls, $context);
        }
    }

    /**
     * The dispatcher asks the service container for a listener by the name it is registered
     * with, so that a listener named by an interface or an abstract class runs as each class
     * the container may build for it, named as the project declares it.
     *
     * @return list<BuiltListener> each such class with the methods Laravel runs for the
     *                             listener that it has; none for a listener left out
     */
    private function built(EventListener $listener, AnalysisContext $context, DiagnosticScope $diagnostics): array
    {
        if ($listener->class === null || $listener->event === null) {
            return [];
        }

        $classes = $context->calls->classesOf($listener->class);

        if ($classes === [] && $context->classes->declaration($listener->class) !== null) {
            $diagnostics->notice("The service container builds no class of the project for {$listener->class}, a listener of {$listener->event}; it is not followed.", $listener->location);
        }

        $built = [];

        foreach ($classes as $class) {
            $methods = $this->methods($listener, $class, $context, $diagnostics);
            $built[] = $methods === [] ? null : new BuiltListener($class, $methods);
        }

        return array_values(array_filter($built));
    }

    /**
     * @param string $class a class the service container may build for the listener
     *
     * @return list<string> the methods Laravel runs for the listener that the class has, the
     *                      one that handles the event first; none for a class without it
     */
    private function methods(EventListener $listener, string $class, AnalysisContext $context, DiagnosticScope $diagnostics): array
    {
        $methods = $this->handlers->forListener($class, $listener->handler(), $context->classes);

        if ($context->classes->composedMethod($class, $methods[0]) === null) {
            $diagnostics->notice($this->missing($listener, $class, $context->classes), $listener->location);

            return [];
        }

        return $context->classes->availableMethods($class, $methods);
    }

    /**
     * Why a listener whose class has no method to handle the event in the project is not
     * followed: the class lacks it, or may take it from a trait or a parent outside the
     * project, which Nexus does not read.
     */
    private function missing(EventListener $listener, string $class, ClassIndex $classes): string
    {
        $method = "{$listener->handler()}()";
        $outside = $classes->outsideParts($class);

        return $outside === []
            ? "{$class} has neither {$method} nor __invoke(), which Laravel runs for {$listener->event}; the listener is not followed."
            : "{$class} has neither {$method} nor __invoke() in the project and may take one from " . implode(', ', $outside) . ", outside it; the listener of {$listener->event} is not followed.";
    }

    /**
     * @param list<string> $events
     */
    private function addListener(BuiltListener $built, array $events, CallGraph $calls, AnalysisContext $context): void
    {
        $handler = $built->methods[0];
        $composed = $context->classes->composedMethod($built->class, $handler);
        $node = new Node(
            NodeId::listener($built->class, $handler),
            NodeKind::Listener,
            "{$built->class}@{$handler}",
            ['class' => $built->class, 'method' => $handler, 'methods' => $built->methods, 'events' => $events, 'in_project' => true],
            $composed === null ? null : $composed->part->methodLocation($composed->name),
        );
        $context->graph->addNode($node);
        $this->uses->add($node, $calls->reachAll($built->class, $built->methods), $context->graph, $context->classes, $context->calls);
    }
}
