<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Laravel\ProjectEvents;
use Nexus\Php\CallGraph;

/**
 * What an analysis reads of the code of a project before its collectors run, for them and for
 * the impact of a change to share: the calls to follow, each method read once, and the
 * listeners of the events.
 */
final readonly class CodeFacts
{
    /**
     * @param CallGraph $calls the methods each method reaches, through the service container and
     *                         the objects code hands the framework too
     * @param ProjectEvents $events the listeners of the events of the project
     */
    public function __construct(
        public CallGraph $calls,
        public ProjectEvents $events,
    ) {}
}
