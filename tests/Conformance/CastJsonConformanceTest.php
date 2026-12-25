<?php

declare(strict_types=1);

use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\BinaryCodec;
use Illuminate\Support\Facades\Facade;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\UnknownValue;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * The JSON Nexus says an attribute gives through the cast, among {@see castTypeFiles()}.
 */
function castJsonOf(string $cast): FieldValue
{
    return withModelClasses(castTypeFiles(), static fn(Project $project, ClassIndex $classes): FieldValue => services()->castJson()->of($classes, $cast));
}

/**
 * An encrypter that keeps the value as it is, so that the column of an encrypted attribute
 * holds the value itself.
 */
function plainEncrypter(): Encrypter&StringEncrypter
{
    return new class implements Encrypter, StringEncrypter {
        public function encrypt(#[SensitiveParameter] $value, $serialize = true): mixed
        {
            return $value;
        }

        public function decrypt($payload, $unserialize = true): mixed
        {
            return $payload;
        }

        public function encryptString(#[SensitiveParameter] $value): string
        {
            return (string) $value;
        }

        public function decryptString($payload): string
        {
            return (string) $payload;
        }

        public function getKey(): string
        {
            return 'nexus';
        }

        public function getAllKeys(): array
        {
            return ['nexus'];
        }

        public function getPreviousKeys(): array
        {
            return [];
        }
    };
}

/**
 * What Eloquent reads from the column through the cast, on a model with a connection, as an
 * AsVector cast asks it for its grammar, and with the encrypter Model::encryptUsing() and the
 * Crypt facade of Laravel's own encrypted casts give.
 */
function readThroughCast(string $cast, mixed $column): mixed
{
    return withRealDatabase('', static function () use ($cast, $column): mixed {
        Facade::getFacadeApplication()?->instance('encrypter', plainEncrypter());
        Model::encryptUsing(plainEncrypter());
        $post = conformanceModel(castTypeFiles(), 'CastJson');
        $namespace = substr($post::class, 0, (int) strrpos($post::class, '\\'));
        $post->mergeCasts(['value' => str_replace('App\Models', $namespace, $cast)]);
        $post->setRawAttributes(['value' => $column]);

        return $post->getAttribute('value');
    });
}

beforeEach(function (): void {
    BinaryCodec::register('nexus', static fn(mixed $value): mixed => $value, static fn(?string $value): ?string => $value);
});

afterEach(function (): void {
    Model::encryptUsing(null);
});

it('tells the JSON Eloquent gives through a cast', function (string $cast, mixed $column): void {
    $json = castJsonOf($cast);
    $value = readThroughCast($cast, $column);

    // Where Nexus cannot tell, there is nothing to compare: a pure enum, for one, json_encode() cannot write.
    if ($json instanceof UnknownValue) {
        expect($value)->not->toBeNull();

        return;
    }

    $written = json_decode(json_encode($value, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

    expect(jsonConforms($json, $written))->toBeTrue('Eloquent gives ' . json_encode($value) . ", Nexus says {$json->key()}.");
})->with('cast json');

it('has a case for every primitive cast type and every cast class of the installed Eloquent', function (): void {
    $types = new ReflectionProperty(Model::class, 'primitiveCastTypes')->getValue();
    $directory = dirname((string) new ReflectionClass(Model::class)->getFileName()) . '/Casts';
    $classes = array_map(static fn(string $file): string => 'illuminate\database\eloquent\casts\\' . strtolower(basename($file, '.php')), glob("{$directory}/As*.php") ?: []);
    $cased = withModelClasses(castTypeFiles(), static fn(Project $project, ClassIndex $classes): array => array_map(
        static fn(array $case): string => strtolower(services()->castTypes()->castType($classes, $case[0])),
        array_values(CAST_JSON),
    ));

    expect($types)->toBeArray()->not->toBeEmpty()
        ->and(array_values(array_diff(is_array($types) ? $types : [], $cased)))->toBe([])
        ->and(array_values(array_diff($classes, array_map(static fn(string $cast): string => explode(':', $cast, 2)[0], $cased))))->toBe([]);
});
