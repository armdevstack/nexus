<?php

declare(strict_types=1);

it('reads the timestamp columns Eloquent sets', function (array $sources, array|string $expected): void {
    $timestamps = readTimestamps($sources);

    // Where Nexus cannot tell, it says so instead; there is nothing to compare.
    if ($timestamps->doubt !== null) {
        expect($expected)->toBeString();

        return;
    }

    $post = conformanceModel($sources, 'Timestamps');

    expect([$timestamps->createdAt, $timestamps->updatedAt])
        ->toBe($post->usesTimestamps() ? [$post->getCreatedAtColumn(), $post->getUpdatedAtColumn()] : [null, null]);
})->with('timestamps');
