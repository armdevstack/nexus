<?php

declare(strict_types=1);

it('gives the key the cast Eloquent gives it', function (array $sources, ?string $type, bool $doubted, ?string $cast): void {
    $post = conformanceModel($sources, 'KeyCasts');
    $key = $post->getKeyName();
    $read = readKeyCast($sources);

    expect(is_string($key) ? $post->getCasts()[$key] ?? null : null)->toBe($cast)
        // A doubt gives the type the cast would be, which Eloquent may leave out.
        ->and($read->doubt === null ? $read->type === $cast : in_array($cast, [$read->type, null], true))->toBeTrue();
})->with('key casts');
