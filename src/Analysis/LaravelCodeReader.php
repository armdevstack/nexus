<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\ApiResources;
use Nexus\Laravel\ClassRoles;
use Nexus\Laravel\HandlerMethods;
use Nexus\Laravel\ModelWrites;
use Nexus\Laravel\ProjectContainerReader;
use Nexus\Laravel\ProjectDispatch;
use Nexus\Laravel\ProjectEventsReader;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassSource;
use Nexus\Php\FrameworkCalls;
use Nexus\Php\ProjectCode;
use Nexus\Project\Project;
use Override;

/**
 * Reads the code of a Laravel project with what Laravel does for it: what its service container
 * builds, and the listeners of its events, the observers of its models among them, so that
 * calls are followed through the container, the facades, the objects code hands Laravel and
 * the models it writes.
 */
final readonly class LaravelCodeReader implements CodeReader
{
    private const string CONTAINER_SOURCE = 'container';

    private const string EVENTS_SOURCE = 'events';

    /**
     * @param ClassSource $source reads the code of each class from the project's files
     * @param FrameworkCalls $framework tells the objects code asks Laravel for and hands it
     * @param ProjectContainerReader $container reads what the service container builds
     * @param ProjectEventsReader $events reads the listeners of the events
     * @param HandlerMethods $handlers tells the methods Laravel runs for an object handed to it
     * @param ClassRoles $roles tells what Laravel takes a class for
     * @param ModelWrites $writes tells the events of a model each call that writes it fires
     * @param ApiResources $resources tells the JSON resource Laravel turns a model into
     */
    public function __construct(
        private ClassSource $source,
        private FrameworkCalls $framework,
        private ProjectContainerReader $container,
        private ProjectEventsReader $events,
        private HandlerMethods $handlers,
        private ClassRoles $roles,
        private ModelWrites $writes,
        private ApiResources $resources,
    ) {}

    /**
     * Reads the service container and the listeners of the events, each noting what it cannot
     * read under its own source; the code of each class is read later, when a call first
     * reaches it.
     */
    #[Override]
    public function read(Project $project, ClassIndex $classes, Diagnostics $diagnostics): CodeFacts
    {
        $container = $this->container->read($classes, $project, $diagnostics->scope(self::CONTAINER_SOURCE));
        $events = $this->events->read($classes, $project, $diagnostics->scope(self::EVENTS_SOURCE));
        $code = new ProjectCode($this->source, $this->framework, $project, $classes, $container, new ProjectDispatch($events, $this->handlers, $this->roles, $this->writes, $this->resources));

        return new CodeFacts(new CallGraph($code), $events);
    }
}
