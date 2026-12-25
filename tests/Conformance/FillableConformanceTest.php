<?php

declare(strict_types=1);

it('reads the fillable attributes Eloquent keeps', function (array $sources, array|string $expected): void {
    $fillable = readFillable($sources);

    // Where Nexus cannot tell, it says so instead; there is nothing to compare.
    if ($fillable->doubt !== null) {
        expect($expected)->toBeString();

        return;
    }

    $eloquent = conformanceModel($sources, 'Fillable')->getFillable();
    sort($eloquent, SORT_STRING);
    $read = array_keys($fillable->names);
    sort($read, SORT_STRING);

    expect($read)->toBe($eloquent);
})->with('fillable');
