<?php

declare(strict_types=1);

use Nexus\Laravel\NamedAttribute;

it('reads the attributes a resource takes from what it wraps', function (array $sources, array|string $expected): void {
    $attributes = readResourceAttributes(['Post' => 'class Post extends Model {}', ...$sources]);

    expect($attributes->doubt === null
        ? array_values(array_map(static fn(NamedAttribute $name): string => "{$name->name} by {$name->declaredBy} at {$name->location}", $attributes->names))
        : "doubt at {$attributes->doubt->location}: {$attributes->doubt->reason}")->toBe($expected);
})->with('resource attributes');
