<?php

declare(strict_types=1);

use Nexus\Project\Directories;
use Nexus\Project\DirectoryFailed;

beforeEach(function (): void {
    $this->root = temporaryDirectory();
    $this->directories = new Directories();
});

afterEach(function (): void {
    removeDirectory($this->root);
});

it('creates a directory with its parents and leaves one that exists alone', function (): void {
    $this->directories->create("{$this->root}/.nexus/coverage");
    $this->directories->create("{$this->root}/.nexus/coverage");

    expect("{$this->root}/.nexus/coverage")->toBeDirectory();
});

it('refuses to create a directory where a symbolic link is', function (): void {
    $elsewhere = temporaryDirectory();
    symlink($elsewhere, "{$this->root}/.nexus");

    try {
        expect(fn() => $this->directories->create("{$this->root}/.nexus"))
            ->toThrow(DirectoryFailed::class, "Cannot create {$this->root}/.nexus: mkdir(): File exists");
    } finally {
        removeDirectory($elsewhere);
    }
});

it('writes a file, replacing one that is there', function (): void {
    $this->directories->write("{$this->root}/Post.php", "<?php\n");
    $this->directories->write("{$this->root}/Post.php", "<?php\n\nfinal class Post {}\n");

    expect(file_get_contents("{$this->root}/Post.php"))->toBe("<?php\n\nfinal class Post {}\n");
});

it('reports a file it cannot write', function (): void {
    expect(fn() => $this->directories->write("{$this->root}/missing/Post.php", "<?php\n"))
        ->toThrow(DirectoryFailed::class, "Cannot write {$this->root}/missing/Post.php: file_put_contents(");
});

it('removes a directory only when it holds nothing', function (): void {
    writeFiles($this->root, ['full/index.sqlite' => 'graph']);
    mkdir("{$this->root}/empty");
    symlink("{$this->root}/empty", "{$this->root}/linked");

    $this->directories->removeIfEmpty("{$this->root}/full");
    $this->directories->removeIfEmpty("{$this->root}/linked");
    $this->directories->removeIfEmpty("{$this->root}/empty");
    $this->directories->removeIfEmpty("{$this->root}/missing");

    expect(scandir($this->root))->toBe(['.', '..', 'full', 'linked'])
        ->and(scandir("{$this->root}/full"))->toBe(['.', '..', 'index.sqlite']);
});

it('removes a directory with everything in it, and links without following them', function (): void {
    $elsewhere = temporaryDirectory();
    writeFiles($elsewhere, ['keep.txt' => 'outside']);
    writeFiles($this->root, ['report/index.xml' => '<phpunit/>', 'report/app/Post.php.xml' => '<phpunit/>']);
    symlink($elsewhere, "{$this->root}/report/app/linked");

    try {
        $this->directories->remove("{$this->root}/report");
        $this->directories->remove("{$this->root}/missing");

        expect("{$this->root}/report")->not->toBeDirectory()
            ->and("{$elsewhere}/keep.txt")->toBeFile();
    } finally {
        removeDirectory($elsewhere);
    }
});

it('removes a link in place of the directory and leaves what it points at', function (): void {
    $elsewhere = temporaryDirectory();
    writeFiles($elsewhere, ['keep.txt' => 'outside']);
    symlink($elsewhere, "{$this->root}/report");

    try {
        $this->directories->remove("{$this->root}/report");

        expect(is_link("{$this->root}/report"))->toBeFalse()
            ->and("{$elsewhere}/keep.txt")->toBeFile();
    } finally {
        removeDirectory($elsewhere);
    }
});

it('puts a new directory in place of the current one', function (): void {
    writeFiles($this->root, ['coverage/index.xml' => 'old', 'coverage/app/Old.php.xml' => 'old', 'coverage.partial/index.xml' => 'new']);

    $this->directories->replace("{$this->root}/coverage", "{$this->root}/coverage.partial");

    expect(file_get_contents("{$this->root}/coverage/index.xml"))->toBe('new')
        ->and("{$this->root}/coverage/app")->not->toBeDirectory()
        ->and("{$this->root}/coverage.partial")->not->toBeDirectory()
        ->and("{$this->root}/coverage.old")->not->toBeDirectory();
});

it('puts a new directory in place when there is none yet', function (): void {
    writeFiles($this->root, ['coverage.partial/index.xml' => 'new']);

    $this->directories->replace("{$this->root}/coverage", "{$this->root}/coverage.partial");

    expect(file_get_contents("{$this->root}/coverage/index.xml"))->toBe('new');
});

it('keeps the current directory when the new one cannot take its place', function (): void {
    writeFiles($this->root, ['coverage/index.xml' => 'old']);

    expect(fn() => $this->directories->replace("{$this->root}/coverage", "{$this->root}/missing"))
        ->toThrow(DirectoryFailed::class, "Cannot move into place {$this->root}/missing: rename(")
        ->and(file_get_contents("{$this->root}/coverage/index.xml"))->toBe('old');
});
