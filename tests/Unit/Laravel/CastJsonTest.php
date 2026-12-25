<?php

declare(strict_types=1);

use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

it('tells the JSON an attribute gives through its cast', function (string $cast, mixed $column, string $json): void {
    expect(withModelClasses(castTypeFiles(), static fn(Project $project, ClassIndex $classes): string => services()->castJson()->of($classes, $cast)->key()))->toBe($json);
})->with('cast json');
