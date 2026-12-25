<?php

declare(strict_types=1);

use Nexus\Project\InvalidProject;
use Nexus\Project\ProjectLoader;

it('loads a Laravel project with its version and autoload paths', function (): void {
    $project = new ProjectLoader()->load(fixturePath('blog'));

    expect($project->root)->toBe(realpath(fixturePath('blog')))
        ->and($project->laravelVersion)->toBe('12.8.1')
        ->and($project->autoload)->toBe(['App\\' => ['app']])
        ->and($project->devAutoload)->toBe(['Tests\\' => ['tests']]);
});

it('leaves the Laravel version unknown without composer.lock', function (): void {
    expect(new ProjectLoader()->load(fixturePath('broken'))->laravelVersion)->toBeNull();
});

it('turns absolute paths into paths relative to the project root', function (): void {
    $project = new ProjectLoader()->load(fixturePath('blog'));

    expect($project->relativePath($project->path('app/Models/User.php')))->toBe('app/Models/User.php')
        ->and($project->relativePath('/somewhere/else.php'))->toBe('/somewhere/else.php');
});

it('reads a project file, but nothing outside the project', function (): void {
    $root = temporaryProject(['app/Post.php' => "<?php\n"]);
    $outside = temporaryDirectory();
    file_put_contents("{$outside}/secret.php", "<?php // secret\n");
    symlink("{$outside}/secret.php", "{$root}/app/Secret.php");

    try {
        $project = new ProjectLoader()->load($root);

        expect($project->read('app/Post.php'))->toBe("<?php\n")
            ->and($project->read('app/Secret.php'))->toBeNull()
            ->and($project->read('../' . basename($outside) . '/secret.php'))->toBeNull()
            ->and($project->read('app/Missing.php'))->toBeNull()
            ->and($project->read('app'))->toBeNull();
    } finally {
        removeDirectory($root);
        removeDirectory($outside);
    }
});

it('rejects a directory that does not exist', function (): void {
    new ProjectLoader()->load(fixturePath('missing'));
})->throws(InvalidProject::class, 'does not exist');

it('rejects a directory without an artisan file', function (): void {
    new ProjectLoader()->load(fixturePath('blog/app'));
})->throws(InvalidProject::class, 'the artisan file is missing');

it('rejects a project that does not require Laravel', function (): void {
    new ProjectLoader()->load(fixturePath('not-laravel'));
})->throws(InvalidProject::class, 'does not require laravel/framework');

it('runs the project with the PHP that runs Nexus by default', function (): void {
    expect(new ProjectLoader()->load(fixturePath('blog'))->phpBinary)->toBe(PHP_BINARY);
});

it('runs the project with the PHP binary it is given', function (): void {
    expect(new ProjectLoader()->load(fixturePath('blog'), PHP_BINARY)->phpBinary)->toBe(PHP_BINARY);
});

it('rejects a PHP binary that cannot be executed', function (): void {
    new ProjectLoader()->load(fixturePath('blog'), fixturePath('blog/composer.json'));
})->throws(InvalidProject::class, 'is not an executable PHP binary');

it('turns a relative PHP path into an absolute one, so artisan finds it from the project root', function (): void {
    $workingDirectory = getcwd();
    chdir(dirname(PHP_BINARY));

    try {
        $phpBinary = new ProjectLoader()->load(fixturePath('blog'), './' . basename(PHP_BINARY))->phpBinary;
    } finally {
        chdir((string) $workingDirectory);
    }

    expect($phpBinary)->toStartWith('/')
        ->and(realpath($phpBinary))->toBe(realpath(PHP_BINARY));
});

it('finds a PHP binary given by name on the PATH', function (): void {
    expect(new ProjectLoader()->load(fixturePath('blog'), 'php')->phpBinary)
        ->toStartWith('/')
        ->toEndWith('/php');
});

it('rejects a PHP binary name that is not on the PATH', function (): void {
    new ProjectLoader()->load(fixturePath('blog'), 'php-that-does-not-exist');
})->throws(InvalidProject::class, 'php-that-does-not-exist is not an executable PHP binary');

it('rejects a composer.json that holds no JSON object, instead of calling it missing', function (string $json): void {
    $root = temporaryDirectory();
    file_put_contents("{$root}/artisan", '');
    file_put_contents("{$root}/composer.json", $json);

    try {
        expect(static fn() => new ProjectLoader()->load($root))
            ->toThrow(InvalidProject::class, 'Cannot read ' . realpath($root) . '/composer.json: it holds no JSON object.');
    } finally {
        removeDirectory($root);
    }
})->with(['null' => 'null', 'a string' => '"laravel/framework"', 'a number' => '13']);

it('leaves the Laravel version unknown when composer.lock cannot be read', function (): void {
    $root = temporaryDirectory();
    file_put_contents("{$root}/artisan", '');
    file_put_contents("{$root}/composer.json", '{"require": {"laravel/framework": "^12.0"}}');
    file_put_contents("{$root}/composer.lock", "<<<<<<< HEAD\n{}\n=======\n{}\n>>>>>>> feature\n");

    try {
        expect(new ProjectLoader()->load($root)->laravelVersion)->toBeNull();
    } finally {
        removeDirectory($root);
    }
});

it('reads composer.json and composer.lock only inside the project', function (): void {
    $root = temporaryProject();
    $outside = temporaryDirectory();
    file_put_contents("{$outside}/composer.lock", '{"packages": [{"name": "laravel/framework", "version": "v99.0.0-secret"}]}');
    file_put_contents("{$outside}/composer.json", '{"require": {"laravel/framework": "^12.0"}}');
    symlink("{$outside}/composer.lock", "{$root}/composer.lock");

    try {
        expect(new ProjectLoader()->load($root)->laravelVersion)->toBeNull();

        unlink("{$root}/composer.json");
        symlink("{$outside}/composer.json", "{$root}/composer.json");

        expect(fn(): mixed => new ProjectLoader()->load($root))
            ->toThrow(InvalidProject::class, 'composer.json links to a file outside the project, which Nexus does not read.');
    } finally {
        removeDirectory($root);
        removeDirectory($outside);
    }
});

it('writes autoload directories the way git writes paths', function (): void {
    $root = temporaryProject([
        'composer.json' => json_encode(['require' => ['laravel/framework' => '^12.0'], 'autoload' => ['psr-4' => [
            'App\\' => './app/',
            'Domain\\' => ['src//Domain/', 'src/../modules/'],
            'Root\\' => './',
        ]], 'autoload-dev' => ['psr-4' => ['Tests\\' => './tests']]], JSON_THROW_ON_ERROR),
    ]);

    try {
        $project = new ProjectLoader()->load($root);

        expect($project->autoload)->toBe(['App\\' => ['app'], 'Domain\\' => ['src/Domain', 'modules'], 'Root\\' => ['']])
            ->and($project->testDirectories())->toBe(['tests']);
    } finally {
        removeDirectory($root);
    }
});
