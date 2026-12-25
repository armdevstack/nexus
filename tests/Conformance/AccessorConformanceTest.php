<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;

/**
 * A Post of the case whose attribute holds null, as a row of the database would.
 *
 * @param array<string, string> $sources as modelFiles() takes them
 */
function postWithNull(array $sources, string $attribute): Model
{
    $post = conformanceModel($sources, 'Accessors');
    $post->setRawAttributes([$attribute => null]);

    return $post;
}

function throwsTypeError(Closure $read): bool
{
    try {
        $read();
    } catch (TypeError) {
        return true;
    }

    return false;
}

it('finds the accessor Eloquent calls, and knows whether it throws on null', function (array $sources, string $attribute): void {
    $accessor = findAccessor($sources, $attribute);
    $post = postWithNull($sources, $attribute);

    // Where Nexus cannot read the getter, Eloquent must still take the method for an accessor.
    if ($accessor?->doubt !== null) {
        expect($post->hasGetMutator($attribute) || $post->hasAttributeMutator($attribute))->toBeTrue();

        return;
    }

    expect($post->hasGetMutator($attribute) || $post->hasAttributeGetMutator($attribute))->toBe($accessor !== null)
        ->and(throwsTypeError(static fn(): mixed => $post->getAttribute($attribute)))->toBe($accessor->rejectsNull ?? false);
})->with('accessors');
