<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\ApiResources;
use Nexus\Laravel\ClassRoles;
use Nexus\Laravel\HandlerMethods;
use Nexus\Laravel\ModelWrites;
use Nexus\Laravel\ProjectContainer;
use Nexus\Laravel\ProjectDispatch;
use Nexus\Laravel\ProjectEvents;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassSource;
use Nexus\Php\FrameworkCalls;
use Nexus\Php\ProjectCode;
use Nexus\Project\Project;
use Override;

/**
 * Reads the code of a project as plain PHP, for an analysis whose collectors follow no calls:
 * it reads neither the service container nor the listeners of the events, so it costs nothing
 * and notes nothing about them.
 */
final readonly class PlainCodeReader implements CodeReader
{
    /**
     * @param ClassSource $source reads the code of each class from the project's files
     * @param FrameworkCalls $framework tells the objects code asks Laravel for and hands it
     * @param HandlerMethods $handlers tells the methods Laravel runs for an object handed to it
     * @param ClassRoles $roles tells what Laravel takes a class for
     * @param ModelWrites $writes tells the events of a model each call that writes it fires
     * @param ApiResources $resources tells the JSON resource Laravel turns a model into
     */
    public function __construct(
        private ClassSource $source,
        private FrameworkCalls $framework,
        private HandlerMethods $handlers,
        private ClassRoles $roles,
        private ModelWrites $writes,
        private ApiResources $resources,
    ) {}

    /**
     * The code of the classes, with no binding of the container and no listener.
     */
    #[Override]
    public function read(Project $project, ClassIndex $classes, Diagnostics $diagnostics): CodeFacts
    {
        $code = new ProjectCode($this->source, $this->framework, $project, $classes, new ProjectContainer(), new ProjectDispatch(new ProjectEvents(), $this->handlers, $this->roles, $this->writes, $this->resources));

        return new CodeFacts(new CallGraph($code), new ProjectEvents());
    }
}
