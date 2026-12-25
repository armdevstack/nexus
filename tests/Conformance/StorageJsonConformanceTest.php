<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Storage;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\StorageJson;
use PhpParser\Node\Stmt\Expression;
use PhpParser\ParserFactory;

/**
 * The arguments a method of a disk needs after the path.
 */
const STORAGE_ARGUMENTS = ['temporaryurl' => [new DateTimeImmutable('2030-01-01')]];

/**
 * The JSON Nexus tells of a call, as the code writes it.
 */
function storageJsonOf(string $call): ?FieldValue
{
    $statement = new ParserFactory()->createForHostVersion()->parse("<?php {$call};")[0] ?? null;

    return $statement instanceof Expression ? new StorageJson()->of($statement->expr) : throw new LogicException("{$call} is no expression.");
}

/**
 * Gives the facade a local disk with one file, note.txt, for the time of the test.
 *
 * @param Closure(): void $test
 */
function withRealDisk(Closure $test): void
{
    $directory = temporaryDirectory();
    writeFiles($directory, ['note.txt' => 'A note']);
    $app = new Container();
    $app->instance('config', [
        'filesystems.default' => 'local',
        'filesystems.disks.local' => ['driver' => 'local', 'root' => $directory, 'url' => 'https://example.com/storage'],
    ]);
    $app->instance('filesystem', new FilesystemManager($app));
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);
    // The local disk silences what PHP warns of a file that is not there, and Pest would show it.
    set_error_handler(static fn(): bool => true, E_WARNING);

    try {
        Storage::disk('local')->buildTemporaryUrlsUsing(function (string $path): string {
            /** @var FilesystemAdapter $this Laravel binds the closure to the disk */
            return "{$this->url($path)}?signed";
        });
        $test();
    } finally {
        restore_error_handler();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        removeDirectory($directory);
    }
}

it('tells the JSON each method of a disk gives, as a real disk gives it', function (string $method, string $path): void {
    withRealDisk(function () use ($method, $path): void {
        // Laravel throws for the size and the date of a file that is not there, which gives no JSON.
        if ($path !== 'note.txt' && in_array($method, ['size', 'lastmodified'], true)) {
            expect(static fn(): mixed => Storage::disk('local')->{$method}($path))->toThrow(Exception::class);

            return;
        }

        $arguments = [$path, ...STORAGE_ARGUMENTS[$method] ?? []];

        foreach (["Storage::{$method}(\$path)" => Storage::{$method}(...$arguments), "Storage::disk('local')->{$method}(\$path)" => Storage::disk('local')->{$method}(...$arguments)] as $call => $value) {
            $json = storageJsonOf($call);
            expect($json !== null && jsonConforms($json, json_decode(json_encode($value, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR)))->toBeTrue("{$call} gives " . json_encode($value) . ", Nexus says {$json?->key()}.");
        }
    });
})->with(StorageJson::known())->with(['note.txt', 'missing.txt']);

it('tells no JSON of a call on anything but a disk, or of a method it does not know', function (string $call): void {
    expect(storageJsonOf($call))->toBeNull();
})->with([
    'another class' => 'Disk::url($path)',
    'another object' => '$disk->url($path)',
    'a method of the facade that gives no disk' => 'Storage::fake()->url($path)',
    'a method Nexus does not know' => 'Storage::files($path)',
    'a closure of the method' => 'Storage::url(...)',
    'no call' => '$path',
]);
