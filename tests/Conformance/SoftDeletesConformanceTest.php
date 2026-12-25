<?php

declare(strict_types=1);

it('reads the soft delete column Eloquent filters on', function (array $sources, ?string $expected): void {
    $softDeletes = readSoftDeletes($sources);

    // Where Nexus cannot tell, it says so instead; there is nothing to compare.
    if ($softDeletes->doubt !== null) {
        expect($expected)->toBeString();

        return;
    }

    $post = conformanceModel($sources, 'SoftDeletes');

    expect($softDeletes->column)->toBe(method_exists($post, 'getDeletedAtColumn') ? $post->getDeletedAtColumn() : null);
})->with('soft deletes');
