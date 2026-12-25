<?php

declare(strict_types=1);

use Nexus\Benchmark\BacktestFailed;
use Nexus\Benchmark\Dependencies;
use Nexus\Project\BoundedCommand;
use Nexus\Project\Directories;

beforeEach(function (): void {
    $this->project = temporaryProject([
        'bootstrap/cache/packages.php' => "<?php return [];\n",
        'bootstrap/cache/services.php' => "<?php return [];\n",
        'bootstrap/cache/routes-v7.php' => "<?php\n",
    ]);
    $this->tools = temporaryDirectory();
    $this->dependencies = new Dependencies(new BoundedCommand(timeoutSeconds: 30.0), new Directories());
});

afterEach(function (): void {
    removeDirectory($this->project);
    removeDirectory($this->tools);
});

it('installs the dependencies with composer, without its scripts, and has Laravel read the packages again', function (): void {
    writeFiles($this->tools, ['composer' => "<?php\n\nfile_put_contents('installed.txt', implode(' ', array_slice(\$argv, 1)));\n"]);

    $this->dependencies->install(services()->projectLoader()->load($this->project), "{$this->tools}/composer");

    expect(file_get_contents("{$this->project}/installed.txt"))->toBe('install --no-interaction --no-progress --no-scripts --no-ansi')
        ->and("{$this->project}/bootstrap/cache/packages.php")->not->toBeFile()
        ->and("{$this->project}/bootstrap/cache/services.php")->not->toBeFile()
        ->and("{$this->project}/bootstrap/cache/routes-v7.php")->toBeFile();
});

it('explains an install that failed by the last lines composer printed', function (): void {
    writeFiles($this->tools, ['composer' => "<?php\n\nfwrite(STDERR, \"Installing dependencies from lock file\\n\\n  Problem 1\\n    - laravel/framework v12.0.0 requires php ^8.2\\n\");\nexit(2);\n"]);

    expect(fn() => $this->dependencies->install(services()->projectLoader()->load($this->project), "{$this->tools}/composer"))
        ->toThrow(BacktestFailed::class, 'composer install failed: Installing dependencies from lock file Problem 1 - laravel/framework v12.0.0 requires php ^8.2');
});
