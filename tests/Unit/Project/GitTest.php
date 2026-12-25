<?php

declare(strict_types=1);

use Nexus\Project\BoundedCommand;
use Nexus\Project\Git;
use Nexus\Project\GitFailed;
use Nexus\Project\Project;
use Symfony\Component\Process\Process;

/**
 * A repository with a Laravel project in site/, on a feature branch that changed one line of
 * app/Post.php after main moved on.
 */
function featureBranch(string $repository): Project
{
    writeFiles($repository, [
        'README.md' => "Shop\n",
        'site/artisan' => "<?php\n",
        'site/composer.json' => '{"require": {"laravel/framework": "^13.0"}}',
        'site/app/Post.php' => "<?php\n\nclass Post\n{\n}\n",
    ]);
    runGit($repository, 'init', '-q', '-b', 'main');
    runGit($repository, 'add', '.');
    runGit($repository, 'commit', '-q', '-m', 'Start');
    runGit($repository, 'checkout', '-q', '-b', 'feature');
    writeFiles($repository, ['site/app/Post.php' => "<?php\n\nfinal class Post\n{\n}\n"]);
    runGit($repository, 'commit', '-q', '-am', 'Seal the post');
    runGit($repository, 'checkout', '-q', 'main');
    writeFiles($repository, ['site/app/MainOnly.php' => "<?php\n"]);
    runGit($repository, 'add', '.');
    runGit($repository, 'commit', '-q', '-m', 'Main moves on');
    runGit($repository, 'checkout', '-q', 'feature');
    writeFiles($repository, ['README.md' => "Shop and blog\n", 'site/app/Draft.php' => "<?php\n"]);

    return services()->projectLoader()->load("{$repository}/site");
}

beforeEach(function (): void {
    $this->repository = temporaryDirectory();
    $this->git = new Git(new BoundedCommand(timeoutSeconds: 30.0));
});

afterEach(function (): void {
    removeDirectory($this->repository);
});

it('reads the changes since the merge base, inside the project only, without context lines', function (): void {
    $project = featureBranch($this->repository);
    $diff = $this->git->diff($project, 'main');

    expect($diff)->toContain("--- a/app/Post.php\n+++ b/app/Post.php\n@@ -3 +3 @@\n-class Post\n+final class Post\n")
        ->not->toContain('MainOnly')
        ->not->toContain('README')
        ->and($this->git->untracked($project))->toBe(['app/Draft.php']);
});

it('refuses a base revision that git would read as an option', function (): void {
    $this->git->diff(featureBranch($this->repository), '--output=/tmp/nexus');
})->throws(GitFailed::class, '"--output=/tmp/nexus" cannot be a base revision');

it('reports a base revision git does not know', function (): void {
    $this->git->diff(featureBranch($this->repository), 'nowhere');
})->throws(GitFailed::class, 'git diff exited with code 128: fatal:');

it('finds the repository of the project even when git hook variables point elsewhere', function (): void {
    $project = featureBranch($this->repository);
    $_ENV['GIT_DIR'] = '.git';
    $_ENV['GIT_INDEX_FILE'] = '.git/elsewhere';

    try {
        $diff = $this->git->diff($project, 'main');
        $untracked = $this->git->untracked($project);
    } finally {
        unset($_ENV['GIT_DIR'], $_ENV['GIT_INDEX_FILE']);
    }

    expect($diff)->toContain("+final class Post\n")
        ->and($untracked)->toBe(['app/Draft.php']);
});

it('leaves out what Nexus writes in .nexus, whatever pathspec settings git has', function (): void {
    $project = featureBranch($this->repository);
    writeFiles($this->repository, ['site/.nexus/index.sqlite' => 'graph', 'site/.nexus/coverage/index.xml' => '<phpunit/>']);
    $_ENV['GIT_LITERAL_PATHSPECS'] = '1';

    try {
        $diff = $this->git->diff($project, 'main');
        $untracked = $this->git->untracked($project);
    } finally {
        unset($_ENV['GIT_LITERAL_PATHSPECS']);
    }

    expect($diff)->toContain("+final class Post\n")
        ->and($untracked)->toBe(['app/Draft.php']);
});

it('tells the commit where HEAD branched from the base revision', function (): void {
    $project = featureBranch($this->repository);

    expect($this->git->mergeBase($project, 'main'))->toBe(trim(gitOutput($this->repository, 'rev-parse', 'main~1')));
});

it('refuses a base revision for the merge base that git would read as an option', function (): void {
    $this->git->mergeBase(featureBranch($this->repository), '--output=/tmp/nexus');
})->throws(GitFailed::class, '"--output=/tmp/nexus" cannot be a base revision');

it('reads the files of the project at a commit from git alone, not from the work tree', function (): void {
    $project = featureBranch($this->repository);

    expect($this->git->files($project, $this->git->mergeBase($project, 'main'), static fn(string $path): bool => true))->toBe([
        'app/Post.php' => "<?php\n\nclass Post\n{\n}\n",
        'artisan' => "<?php\n",
        'composer.json' => '{"require": {"laravel/framework": "^13.0"}}',
    ]);
});

it('reads only the regular files the filter wants, never a link, a submodule or .nexus', function (): void {
    $project = featureBranch($this->repository);
    writeFiles($this->repository, ['site/notes.txt' => "Notes\n", 'site/.nexus/index.php' => "<?php\n"]);
    symlink('Post.php', "{$this->repository}/site/app/Linked.php");
    runGit($this->repository, 'add', '--force', '.');
    runGit($this->repository, 'update-index', '--add', '--cacheinfo', '160000,' . trim(gitOutput($this->repository, 'rev-parse', 'main')) . ',site/app/Module.php');
    runGit($this->repository, 'commit', '-q', '-m', 'Add the rest');

    expect(array_keys($this->git->files($project, 'HEAD', static fn(string $path): bool => str_ends_with($path, '.php'))))
        ->toBe(['app/Draft.php', 'app/Post.php']);
});

it('refuses a file of a crafted commit whose path leads out of the directory', function (): void {
    $project = featureBranch($this->repository);
    $repository = $this->repository;
    $git = static fn(string $input, string ...$arguments): string => trim(new Process(['git', ...$arguments], $repository, input: $input)->mustRun()->getOutput());
    $blob = $git("<?php\n", 'hash-object', '-w', '--stdin');
    $inner = $git("100644 blob {$blob}\tevil.php\n", 'mktree');
    $site = $git("040000 tree {$inner}\t..\n100644 blob {$blob}\tartisan\n", 'mktree');
    $root = $git("040000 tree {$site}\tsite\n", 'mktree');
    $commit = $git('', '-c', 'user.name=Nexus', '-c', 'user.email=nexus@example.invalid', 'commit-tree', '-m', 'Crafted', $root);

    expect(fn() => $this->git->files($project, $commit, static fn(string $path): bool => str_ends_with($path, '.php')))
        ->toThrow(GitFailed::class, 'git names a file "../evil.php", which Nexus will not write')
        ->and($this->git->files($project, $commit, static fn(string $path): bool => $path === 'artisan'))->toBe(['artisan' => "<?php\n"]);
});
