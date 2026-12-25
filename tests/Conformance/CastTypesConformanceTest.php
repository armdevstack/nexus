<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;

/**
 * Whether Eloquent gives null when it reads a NULL column through the cast: false when it
 * gives a value or throws.
 */
function eloquentReadsNullThrough(string $cast): bool
{
    $post = conformanceModel(castTypeFiles(), 'CastTypes');
    $namespace = substr($post::class, 0, (int) strrpos($post::class, '\\'));
    $post->mergeCasts(['value' => str_replace('App\Models', $namespace, $cast)]);
    $post->setRawAttributes(['value' => null]);

    try {
        return $post->getAttribute('value') === null;
    } catch (Throwable) {
        return false;
    }
}

it('reads NULL through a cast as Eloquent does', function (string $cast): void {
    expect(castKeepsNull($cast))->toBe(eloquentReadsNullThrough($cast));
})->with('cast types');

it('knows every primitive cast type of the installed Eloquent', function (): void {
    $types = new ReflectionProperty(Model::class, 'primitiveCastTypes')->getValue();

    expect($types)->toBeArray()->not->toBeEmpty();

    foreach (is_array($types) ? $types : [] as $type) {
        expect(castKeepsNull((string) $type))->toBeTrue("{$type} is a primitive cast type.");
    }
});

it('knows every cast class of the installed Eloquent, each reading NULL as null', function (): void {
    $directory = dirname((string) new ReflectionClass(Model::class)->getFileName()) . '/Casts';
    $classes = array_map(static fn(string $file): string => 'Illuminate\Database\Eloquent\Casts\\' . basename($file, '.php'), glob("{$directory}/As*.php") ?: []);

    expect($classes)->not->toBeEmpty();

    foreach ($classes as $class) {
        // AsBinary needs the format it decodes.
        $cast = str_ends_with($class, '\AsBinary') ? "{$class}:uuid" : $class;

        expect(castKeepsNull($cast))->toBeTrue("Nexus does not know {$cast}.")
            ->and(eloquentReadsNullThrough($cast))->toBeTrue("Eloquent does not read NULL through {$cast} as null.");
    }
});
