<?php

declare(strict_types=1);

namespace Nexus\Analysis;

use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * Reads, once per analysis and before any collector runs, the code the collectors follow calls
 * through, with what the framework does for that code that no call in it shows.
 */
interface CodeReader
{
    /**
     * @param ClassIndex $classes the classes of the project, indexed a moment ago
     * @param Diagnostics $diagnostics where to note what cannot be read
     */
    public function read(Project $project, ClassIndex $classes, Diagnostics $diagnostics): CodeFacts;
}
