<?php

declare(strict_types=1);

it('finds a mutator exactly where Eloquent does', function (array $sources, string $attribute): void {
    $mutator = findMutator($sources, $attribute);
    $post = conformanceModel($sources, 'Mutators');

    // Where Nexus cannot tell, Eloquent must still find a method of that name to ask.
    if ($mutator?->doubt !== null) {
        expect(method_exists($post, lcfirst(str_replace('_', '', ucwords($attribute, '_')))))->toBeTrue();

        return;
    }

    expect($post->hasSetMutator($attribute) || $post->hasAttributeSetMutator($attribute))->toBe($mutator !== null);
})->with('mutators');
