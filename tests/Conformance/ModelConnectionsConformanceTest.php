<?php

declare(strict_types=1);

it('reads the connection Eloquent gives a model', function (array $sources, ?string $name, bool $doubted, ?string $eloquent): void {
    expect(conformanceModel($sources, 'ModelConnections')->getConnectionName())->toBe($eloquent)
        // Where Nexus doubts the connection it names none.
        ->and(readModelConnection($sources)->name)->toBe($doubted ? null : $eloquent);
})->with('model connections');
