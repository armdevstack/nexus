<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Impact\Diff\FileChange;
use Nexus\Impact\Diff\FileStatus;
use Nexus\Impact\Diff\Hunk;
use Nexus\Impact\Diff\UnifiedDiff;
use Nexus\Project\Git;
use Nexus\Project\GitFailed;
use Nexus\Project\Project;
use Override;

/**
 * The changes git reports from the point where the current branch left the base to the files
 * on disk, uncommitted ones included, plus the files git does not track yet. Paths are
 * relative to the project, so a project inside a larger repository sees only its own files.
 */
final readonly class GitChangeSource implements ChangeSource
{
    /**
     * @param Git $git runs git in the project
     * @param UnifiedDiff $diff reads the diff git writes into file changes
     */
    public function __construct(
        private Git $git,
        private UnifiedDiff $diff,
    ) {}

    /**
     * Reads the diff, then adds each file git neither tracks nor ignores as a new file: one
     * hunk of all its lines for a PHP file, to place in its classes, and no hunk for an empty
     * file or another kind of file.
     *
     * @throws ChangesUnavailable when git fails, for example on a base it does not know
     */
    #[Override]
    public function changes(Project $project, string $base): array
    {
        try {
            $changes = $this->diff->parse($this->git->diff($project, $base));
            $untracked = $this->git->untracked($project);
        } catch (GitFailed $failure) {
            throw ChangesUnavailable::because($failure);
        }

        foreach ($untracked as $path) {
            $changes[] = new FileChange($path, FileStatus::Added, $this->hunks($project, $path));
        }

        return $changes;
    }

    /**
     * @return list<Hunk> one hunk of every line of a new PHP file, to place in its classes; other
     *                    files are placed by their path alone
     */
    private function hunks(Project $project, string $path): array
    {
        $content = str_ends_with($path, '.php') ? $project->read($path) : null;

        if ($content === null || $content === '') {
            return [];
        }

        return [new Hunk(1, substr_count($content, "\n") + (str_ends_with($content, "\n") ? 0 : 1))];
    }
}
