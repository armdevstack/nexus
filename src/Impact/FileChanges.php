<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Graph;
use Nexus\Php\ClassIndex;

/**
 * Places a change to one kind of file that declares no class, such as a route file or a config
 * file, on what the change does.
 */
interface FileChanges
{
    /**
     * @param ClassIndex $classes the project classes now
     * @param Graph $graph the graph of the project now
     *
     * @return ChangeSet|null the changes it places, or an empty set for a file that does the
     *                        same; null for a file of another kind and for a change it cannot
     *                        place
     */
    public function changes(FileVersions $file, ClassIndex $classes, Graph $graph): ?ChangeSet;
}
