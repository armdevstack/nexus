<?php

declare(strict_types=1);

use Nexus\Laravel\NamedAttribute;

it('reads the attributes a model lets fill() set', function (array $sources, array|string $expected): void {
    $fillable = readFillable($sources);

    expect($fillable->doubt === null
        ? array_values(array_map(static fn(NamedAttribute $name): string => "{$name->name} by {$name->declaredBy} at {$name->location}", $fillable->names))
        : "doubt at {$fillable->doubt->location}: {$fillable->doubt->reason}")->toBe($expected);
})->with('fillable');

it('takes the column of a JSON path to be the one before its first arrow', function (): void {
    expect(readFillable(['Post' => "class Post extends Model\n{\n    protected \$fillable = ['options->theme->dark'];\n}"])->names['options->theme->dark']->column())
        ->toBe('options');
});
