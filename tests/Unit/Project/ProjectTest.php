<?php

declare(strict_types=1);

use Nexus\Project\InvalidProject;
use Nexus\Project\Project;

it('places the files Nexus writes inside the .nexus directory of the project', function (): void {
    $project = new Project('/projects/blog', '12.0.0', []);

    expect($project->nexusPath('index.sqlite'))->toBe('/projects/blog/.nexus/index.sqlite')
        ->and($project->nexusPath('coverage'))->toBe('/projects/blog/.nexus/coverage');
});

it('refuses a .nexus directory that is a symbolic link', function (): void {
    $root = temporaryProject();
    $elsewhere = temporaryDirectory();
    symlink($elsewhere, "{$root}/.nexus");

    try {
        expect(fn(): string => new Project($root, '12.0.0', [])->nexusPath('index.sqlite'))
            ->toThrow(InvalidProject::class, '.nexus is a symbolic link. Nexus writes only into a real .nexus directory inside the project; remove the link.');
    } finally {
        removeDirectory($root);
        removeDirectory($elsewhere);
    }
});

it('tells the namespace of the app directory from the PSR-4 autoload', function (array $autoload, ?string $expected): void {
    expect(new Project('/projects/blog', '12.0.0', $autoload)->appNamespace())->toBe($expected);
})->with([
    'a new project' => [['App\\' => ['app/'], 'Database\\Factories\\' => ['database/factories/']], 'App\\'],
    'another name, written from the root' => [['Domain\\' => ['src/'], 'Shop\\' => ['./app']], 'Shop\\'],
    'no prefix for it' => [['Domain\\' => ['src/']], null],
]);

it('matches a pattern below the root only, whatever characters the path of the root has', function (): void {
    $parent = temporaryDirectory();
    $root = "{$parent}/[client] blog*";
    mkdir("{$root}/app/Listeners", 0o755, true);
    mkdir("{$parent}/shared", 0o755, true);
    mkdir("{$parent}/c", 0o755, true);
    touch("{$root}/app/Listeners/SendReceipt.php");

    try {
        $project = new Project($root, '12.0.0', []);
        $relative = static fn(array $paths): array => array_map($project->relativePath(...), $paths);

        expect($relative($project->glob('app/*/*.php')))->toBe(['app/Listeners/SendReceipt.php'])
            ->and($relative($project->glob('', GLOB_ONLYDIR)))->toBe([''])
            ->and($project->glob('../*', GLOB_ONLYDIR))->toBe([])
            ->and($project->relativePath($root))->toBe('');
    } finally {
        removeDirectory($parent);
    }
});
