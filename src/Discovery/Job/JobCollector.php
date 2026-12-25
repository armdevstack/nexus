<?php

declare(strict_types=1);

namespace Nexus\Discovery\Job;

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Discovery\ModelUses;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Laravel\ClassRoles;
use Nexus\Laravel\EventListener;
use Nexus\Laravel\HandlerMethods;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassInfo;
use Override;

/**
 * Adds the jobs of the project to the graph, each linked to the models its code uses, so that
 * a change can be traced to the work the queue runs, which no route shows. A job is a class
 * Laravel runs as one, as {@see ClassRoles::isJob()} tells; a queued listener is left to
 * the listeners. Runs after the model collector, whose nodes it connects.
 */
final readonly class JobCollector implements Collector
{
    /**
     * @param ClassRoles $roles tells the classes Laravel runs as jobs
     * @param HandlerMethods $handlers tells the methods it runs for them
     * @param ModelUses $uses links a job to the models its code names
     */
    public function __construct(
        private ClassRoles $roles,
        private HandlerMethods $handlers,
        private ModelUses $uses,
    ) {}

    /**
     * The source of its diagnostics.
     */
    #[Override]
    public function name(): string
    {
        return 'jobs';
    }

    /**
     * False: the code of each job is parsed, never run.
     */
    #[Override]
    public function runsProjectCode(): bool
    {
        return false;
    }

    /**
     * Adds a `job` node for each job, with the methods the queue runs for it, and a `uses`
     * edge to every model their code names, certain in those methods themselves.
     */
    #[Override]
    public function collect(AnalysisContext $context): void
    {
        $calls = $context->calls;
        $listeners = array_flip(array_map(
            static fn(EventListener $listener): string => strtolower((string) $listener->class),
            array_filter($context->events->allListeners(), static fn(EventListener $listener): bool => $listener->class !== null),
        ));

        foreach ($context->classes->all() as $class) {
            if (! isset($listeners[strtolower($class->name)]) && $this->roles->isJob($class->name, $context->classes)) {
                $this->addJob($class, $calls, $context);
            }
        }
    }

    private function addJob(ClassInfo $class, CallGraph $calls, AnalysisContext $context): void
    {
        $methods = $context->classes->availableMethods($class->name, $this->handlers->forJob($class->name, $context->classes));
        $node = new Node(NodeId::job($class->name), NodeKind::Job, $class->name, ['class' => $class->name, 'method' => $methods[0], 'methods' => $methods, 'in_project' => true], $class->location);
        $context->graph->addNode($node);
        $this->uses->add($node, $calls->reachAll($class->name, $methods), $context->graph, $context->classes, $context->calls);
    }
}
