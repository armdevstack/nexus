<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Container\Container;
use Illuminate\Support\Carbon as LaravelCarbon;
use Illuminate\Support\DateFactory;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Facade;
use Nexus\Laravel\DateJson;
use Nexus\Laravel\DateMembers;
use Nexus\Laravel\ScalarValue;
use PhpParser\Node\Stmt\Expression;
use PhpParser\ParserFactory;

/**
 * The JSON Nexus tells of an expression, as the code writes it.
 */
function dateJsonOf(string $expression): ?ScalarValue
{
    $statement = new ParserFactory()->createForHostVersion()->parse("<?php {$expression};")[0] ?? null;

    return $statement instanceof Expression ? new DateJson(new DateMembers())->of($statement->expr) : throw new LogicException("{$expression} is no expression.");
}

it('tells the JSON of a date the code makes, and of a member, as Carbon gives them', function (string $class, string $factory): void {
    $app = new Container();
    $app->instance('date', new DateFactory());
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($app);

    try {
        $arguments = match ($factory) {
            'parse' => ['2025-01-02 03:04:05'],
            'createfromtimestamp' => [1735787045],
            default => [],
        };
        $date = $class::{$factory}(...$arguments);

        expect(json_decode((string) json_encode($date), flags: JSON_THROW_ON_ERROR))->toBeString()
            ->and(dateJsonOf("{$class}::{$factory}(\$value)"))->toBe(ScalarValue::String)
            ->and($date->toIso8601String())->toBeString()
            ->and(dateJsonOf("{$class}::{$factory}(\$value)->toIso8601String()"))->toBe(ScalarValue::String)
            ->and($date->year)->toBeInt()
            ->and(dateJsonOf("{$class}::{$factory}(\$value)->year"))->toBe(ScalarValue::Integer);
    } finally {
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
    }
})->with([Carbon::class, CarbonImmutable::class, LaravelCarbon::class, Date::class])->with(DateJson::known()[1]);

it('is held against every class it knows', function (): void {
    expect(DateJson::known()[0])->toEqualCanonicalizing(array_map(strtolower(...), [Carbon::class, CarbonImmutable::class, LaravelCarbon::class, Date::class]));
});

it('tells the JSON of the dates the helpers of Laravel make', function (): void {
    expect(dateJsonOf('now()'))->toBe(ScalarValue::String)
        ->and(dateJsonOf('today()->toDateString()'))->toBe(ScalarValue::String)
        ->and(dateJsonOf('now()->timestamp'))->toBe(ScalarValue::Integer);
});

it('tells no JSON of anything else', function (string $expression): void {
    expect(dateJsonOf($expression))->toBeNull();
})->with([
    'a method that may give null' => '\Carbon\Carbon::createFromFormat($format, $value)',
    'a method that gives another date' => 'now()->addDay()',
    'another class' => 'Calendar::parse($value)->toIso8601String()',
    'a closure of the method' => 'now()->toIso8601String(...)',
    'a closure of the helper' => 'now(...)',
    'a member named at runtime' => 'now()->{$member}',
]);
