<?php

declare(strict_types=1);

use Nexus\Project\BaseRevision;
use Nexus\Project\BoundedCommand;
use Nexus\Project\Directories;
use Nexus\Project\Git;
use Nexus\Project\InvalidProject;
use Nexus\Project\Project;

/**
 * A repository with a Laravel project in site/: main holds the project as it was, with files
 * an analysis does not read beside those it does, and HEAD, on a branch, sealed the post and
 * added a draft, then changed the post again without a commit.
 */
function revisionRepository(string $repository): Project
{
    writeFiles($repository, [
        'README.md' => "Shop\n",
        'site/artisan' => "<?php\n",
        'site/composer.json' => '{"require": {"laravel/framework": "^13.0"}}',
        'site/.env.example' => "DB_CONNECTION=sqlite\n",
        'site/README.md' => "Site\n",
        'site/app/Post.php' => "<?php\n\nclass Post\n{\n}\n",
        'site/resources/views/vendor/mail/message.blade.php' => "<p>{{ \$slot }}</p>\n",
        'site/vendor/acme/Tool.php' => "<?php\n",
        'site/storage/cache.php' => "<?php\n",
    ]);
    runGit($repository, 'init', '-q', '-b', 'main');
    runGit($repository, 'add', '.');
    runGit($repository, 'commit', '-q', '-m', 'Start');
    runGit($repository, 'checkout', '-q', '-b', 'feature');
    writeFiles($repository, ['site/app/Post.php' => "<?php\n\nfinal class Post\n{\n}\n", 'site/app/Draft.php' => "<?php\n"]);
    runGit($repository, 'add', '.');
    runGit($repository, 'commit', '-q', '-m', 'Seal the post');
    writeFiles($repository, ['site/app/Post.php' => "<?php\n\nabstract class Post\n{\n}\n"]);

    return services()->projectLoader()->load("{$repository}/site");
}

/**
 * @return array<string, string> the content of each file under the directory by its path
 *                               relative to it, sorted
 */
function writtenFiles(string $directory): array
{
    $files = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
        $files[substr($file->getPathname(), strlen($directory) + 1)] = (string) file_get_contents($file->getPathname());
    }

    ksort($files, SORT_STRING);

    return $files;
}

beforeEach(function (): void {
    $this->repository = temporaryDirectory();
    $this->revision = new BaseRevision(new Git(new BoundedCommand(timeoutSeconds: 30.0)), new Directories());
});

afterEach(function (): void {
    removeDirectory($this->repository);
});

it('lends the files an analysis reads of the project at the merge base, then removes them', function (): void {
    $project = revisionRepository($this->repository);

    $lent = $this->revision->with($project, 'main', static fn(string $directory, string $commit): array => [
        $directory,
        $commit,
        writtenFiles($directory),
        services()->projectLoader()->load($directory)->root === realpath($directory),
    ]);

    expect($lent)->toBe([
        $project->nexusPath(BaseRevision::DIRECTORY),
        trim(gitOutput($this->repository, 'rev-parse', 'main')),
        [
            '.env.example' => "DB_CONNECTION=sqlite\n",
            'app/Post.php' => "<?php\n\nclass Post\n{\n}\n",
            'artisan' => "<?php\n",
            'composer.json' => '{"require": {"laravel/framework": "^13.0"}}',
            'resources/views/vendor/mail/message.blade.php' => "<p>{{ \$slot }}</p>\n",
        ],
        true,
    ])
        ->and($project->path(Project::NEXUS_DIRECTORY))->not->toBeDirectory()
        ->and(file_get_contents($project->path('app/Post.php')))->toBe("<?php\n\nabstract class Post\n{\n}\n")
        ->and(trim(gitOutput($this->repository, 'status', '--porcelain')))->toBe('M site/app/Post.php');
});

it('replaces the files a run before left behind', function (): void {
    $project = revisionRepository($this->repository);
    writeFiles($project->nexusPath(BaseRevision::DIRECTORY), ['app/Stale.php' => "<?php\n"]);

    expect($this->revision->with($project, 'main', static fn(string $directory): bool => file_exists("{$directory}/app/Stale.php")))->toBeFalse();
});

it('keeps .nexus and what else it holds where it was there before', function (): void {
    $project = revisionRepository($this->repository);
    writeFiles($project->path(Project::NEXUS_DIRECTORY), ['index.sqlite' => 'graph']);

    $this->revision->with($project, 'main', static fn(string $directory): bool => true);

    expect(scandir($project->path(Project::NEXUS_DIRECTORY)))->toBe(['.', '..', 'index.sqlite']);
});

it('removes the files when the closure throws', function (): void {
    $project = revisionRepository($this->repository);

    expect(fn() => $this->revision->with($project, 'main', static fn(string $directory): never => throw new RuntimeException('The analysis failed.')))
        ->toThrow(RuntimeException::class, 'The analysis failed.')
        ->and($project->path(Project::NEXUS_DIRECTORY))->not->toBeDirectory();
});

it('writes nothing where .nexus is a symbolic link', function (): void {
    $project = revisionRepository($this->repository);
    $elsewhere = temporaryDirectory();
    symlink($elsewhere, $project->path(Project::NEXUS_DIRECTORY));

    try {
        expect(fn() => $this->revision->with($project, 'main', static fn(string $directory): string => $directory))
            ->toThrow(InvalidProject::class)
            ->and(scandir($elsewhere))->toBe(['.', '..']);
    } finally {
        removeDirectory($elsewhere);
    }
});
