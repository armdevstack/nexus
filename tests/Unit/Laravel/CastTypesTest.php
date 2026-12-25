<?php

declare(strict_types=1);

use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

it('knows which casts Eloquent reads NULL through as null', function (string $cast, bool $keepsNull): void {
    expect(castKeepsNull($cast))->toBe($keepsNull);
})->with('cast types');

it('takes Date for the facade Laravel aliases by default, as class_exists() finds it, not for the date type', function (): void {
    expect(castKeepsNull('Date'))->toBeFalse()
        ->and(castKeepsNull('date'))->toBeTrue();
});

it('says why it cannot tell what Eloquent reads NULL through a cast as', function (string $cast, ?string $doubt): void {
    expect(withModelClasses(castTypeFiles(), static fn(Project $project, ClassIndex $classes): ?string => services()->castTypes()->doubt($classes, $cast)))->toBe($doubt);
})->with([
    'a cast that reads it as null' => ['decimal:2', null],
    'an enum that is Castable' => ['App\Models\CastableStatus', 'The enum App\Models\CastableStatus is Castable: the get() of the caster its castUsing() returns decides what NULL reads as.'],
    'a cast class of the project, with arguments' => ['App\Models\MoneyCast:EUR', 'Nexus does not read the get() of the cast App\Models\MoneyCast, which decides what NULL reads as.'],
    'a class of PHP' => ['DateTime', 'DateTime is a class of PHP, not a cast class: Eloquent throws when it reads the attribute.'],
    'the Date facade' => ['Date', 'Date is the facade Laravel aliases by default, not a cast class: Eloquent throws when it reads the attribute.'],
    'a class outside the project' => ['\Spatie\Enums\Status', 'Spatie\Enums\Status is outside the project, which Nexus does not read: a cast class decides what NULL reads as in its get(), an enum reads it as null.'],
    'a cast Eloquent does not know' => ['boolen', 'Nexus does not know the cast boolen.'],
]);

it('tells which project classes a cast can name', function (string $class, bool $expected): void {
    expect(withModelClasses(castTypeFiles(), static fn(Project $project, ClassIndex $classes): bool => services()->castTypes()->isCastTarget($classes, $class)))->toBe($expected);
})->with([
    'an enum' => ['App\Models\Status', true],
    'a Castable enum' => ['app\models\CASTABLESTATUS', true],
    'a cast class' => ['App\Models\MoneyCast', true],
    'a model' => ['App\Models\Post', false],
    'a class outside the project' => ['App\Models\Missing', false],
]);
