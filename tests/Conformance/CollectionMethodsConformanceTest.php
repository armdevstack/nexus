<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Nexus\Laravel\CollectionMethods;

it('knows every public method of the installed Laravel collection', function (): void {
    $methods = array_filter(new ReflectionClass(Collection::class)->getMethods(ReflectionMethod::IS_PUBLIC), static fn(ReflectionMethod $method): bool => ! str_starts_with($method->getName(), '__'));
    $names = array_values(array_unique(array_map(static fn(ReflectionMethod $method): string => strtolower($method->getName()), $methods)));
    sort($names, SORT_STRING);

    expect(CollectionMethods::NAMES)->toBe($names)
        ->and(CollectionMethods::has('isEmpty'))->toBeTrue()
        ->and(CollectionMethods::has('getUrl'))->toBeFalse();
});
