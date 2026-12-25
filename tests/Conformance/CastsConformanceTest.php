<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;

/**
 * The casts getCasts() gives, written under App\Models as Nexus reads them, without the cast
 * of the key, which getCasts() adds for an incrementing model, and without integer keys,
 * which name no attribute.
 *
 * @return array<string, string>
 */
function eloquentCasts(Model $post): array
{
    $namespace = substr($post::class, 0, (int) strrpos($post::class, '\\'));
    $casts = [];

    foreach ($post->getCasts() as $attribute => $cast) {
        if (is_string($attribute) && ! ($post->getIncrementing() && $attribute === $post->getKeyName())) {
            $casts[$attribute] = str_replace($namespace, 'App\Models', (string) $cast);
        }
    }

    return $casts;
}

it('reads the casts Eloquent builds', function (array $sources): void {
    $casts = readCasts($sources);
    $post = conformanceModel($sources, 'Casts');

    // Where Nexus has a doubt it claims nothing about the casts; Eloquent must still build the model.
    if ($casts->doubt !== null) {
        expect($post)->toBeInstanceOf(Model::class);

        return;
    }

    $eloquent = eloquentCasts($post);
    $expected = $casts->casts;

    // Each case merges an attribute once, in a trait initializer, which runs after casts().
    foreach ($casts->merged as $attribute => $merged) {
        $expected[$attribute] = $merged[array_key_last($merged)];
    }

    // A cast Nexus cannot read must still be one.
    foreach (array_keys($casts->unreadable) as $attribute) {
        expect($eloquent)->toHaveKey($attribute);
        unset($eloquent[$attribute]);
    }

    // A factory of Laravel's casts, such as AsEnumCollection::of(Status::class), is its class
    // alone: Nexus does not read the arguments each factory adds in its own way.
    foreach ($expected as $attribute => $cast) {
        if (str_starts_with($cast, 'Illuminate\\Database\\Eloquent\\Casts\\') && isset($eloquent[$attribute])) {
            $eloquent[$attribute] = explode(':', $eloquent[$attribute], 2)[0];
        }
    }

    ksort($eloquent);
    ksort($expected);

    expect($eloquent)->toBe($expected);
})->with('casts');
