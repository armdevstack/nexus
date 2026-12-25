<?php

declare(strict_types=1);

use Nexus\Impact\Diff\FileChange;
use Nexus\Impact\Diff\Hunk;
use Nexus\Impact\Diff\UnifiedDiff;
use Nexus\Impact\GitChangeSource;
use Nexus\Project\BoundedCommand;
use Nexus\Project\Git;

it('reads the committed and uncommitted changes, with every line of a new PHP file', function (): void {
    $root = temporaryProject(['app/Post.php' => "<?php\n\nclass Post\n{\n}\n"]);

    try {
        runGit($root, 'init', '-q', '-b', 'main');
        runGit($root, 'add', '.');
        runGit($root, 'commit', '-q', '-m', 'Start');
        writeFiles($root, [
            'app/Post.php' => "<?php\n\nfinal class Post\n{\n}\n",
            'app/Draft.php' => "<?php\n\nclass Draft {}\n",
            'public/logo.png' => "\x89PNG",
        ]);
        $source = new GitChangeSource(new Git(new BoundedCommand(timeoutSeconds: 30.0)), new UnifiedDiff());
        $changes = $source->changes(services()->projectLoader()->load($root), 'main');

        expect(array_map(
            static fn(FileChange $change): string => "{$change->status->value} {$change->path} " . json_encode(array_map(
                static fn(Hunk $hunk): array => [$hunk->start, $hunk->count, $hunk->replaced],
                $change->hunks,
            )),
            $changes,
        ))->toBe([
            'modified app/Post.php [[3,1,["class Post"]]]',
            'added app/Draft.php [[1,3,[]]]',
            'added public/logo.png []',
        ]);
    } finally {
        removeDirectory($root);
    }
});
