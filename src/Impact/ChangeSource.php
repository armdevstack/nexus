<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Impact\Diff\FileChange;
use Nexus\Project\Project;

/**
 * Tells what changed in a project since a base revision, for an impact analysis.
 */
interface ChangeSource
{
    /**
     * @return list<FileChange> what changed in the project since the base revision, including
     *                          files that are not committed yet
     *
     * @throws ChangesUnavailable
     */
    public function changes(Project $project, string $base): array;
}
