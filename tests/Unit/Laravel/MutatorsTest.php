<?php

declare(strict_types=1);

it('finds the mutator Eloquent calls to set an attribute', function (array $sources, string $attribute, ?string $expected): void {
    $mutator = findMutator($sources, $attribute);

    expect($mutator === null ? null : "{$mutator->method} at {$mutator->location}" . ($mutator->doubt === null ? '' : ": {$mutator->doubt}"))->toBe($expected);
})->with('mutators');
