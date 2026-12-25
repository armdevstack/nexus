<?php

declare(strict_types=1);

it('reads the column a soft deleting model filters its queries on', function (array $sources, ?string $expected): void {
    $softDeletes = readSoftDeletes($sources);

    expect($softDeletes->doubt === null ? $softDeletes->column : "doubt at {$softDeletes->doubt->location}: {$softDeletes->doubt->reason}")->toBe($expected);
})->with('soft deletes');
