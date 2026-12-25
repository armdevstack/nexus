<?php

declare(strict_types=1);

use Nexus\Laravel\NamedAttribute;

it('reads the attributes a model gives a default in defaults()', function (array $sources, array|string $expected): void {
    $defaults = readDefaultsMethod($sources);

    expect($defaults->doubt === null
        ? array_values(array_map(static fn(NamedAttribute $name): string => "{$name->name} by {$name->declaredBy} at {$name->location}", $defaults->names))
        : "doubt at {$defaults->doubt->location}: {$defaults->doubt->reason}")->toBe($expected);
})->with('defaults method');
