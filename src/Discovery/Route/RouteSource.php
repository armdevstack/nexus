<?php

declare(strict_types=1);

namespace Nexus\Discovery\Route;

use Nexus\Analysis\CollectorFailed;
use Nexus\Project\Project;

/**
 * Where the registered routes of a project come from.
 */
interface RouteSource
{
    /**
     * @return list<mixed> the entries as `route:list --json` prints them
     *
     * @throws CollectorFailed when the routes cannot be read at all
     */
    public function entries(Project $project): array;
}
