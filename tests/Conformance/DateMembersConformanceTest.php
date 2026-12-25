<?php

declare(strict_types=1);

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Nexus\Laravel\DateMembers;
use Nexus\Laravel\ScalarValue;

/**
 * The arguments a method of a date needs, which the others are called without.
 */
const DATE_MEMBER_ARGUMENTS = ['format' => ['Y-m-d'], 'isoformat' => ['YYYY'], 'translatedformat' => ['F']];

it('tells the JSON each member of a date gives, as the date Eloquent casts a stored date to gives it', function (string $member, bool $isCall, string $cast): void {
    $schema = "        Schema::create('events', function (Blueprint \$table) {\n            \$table->id();\n            \$table->dateTime('at');\n            \$table->date('on');\n        });";
    $json = withRealDatabase($schema, static function (Connection $connection) use ($member, $isCall, $cast): mixed {
        $connection->table('events')->insert(['at' => '2025-01-02 03:04:05', 'on' => '2025-01-02']);
        $event = new class extends Model {
            public $timestamps = false;

            protected $table = 'events';

            protected $casts = ['at' => 'datetime', 'on' => 'immutable_date'];
        };
        $date = $event->newQuery()->firstOrFail()->getAttribute($cast === 'datetime' ? 'at' : 'on');
        $value = $isCall ? $date->{$member}(...DATE_MEMBER_ARGUMENTS[strtolower($member)] ?? []) : $date->{$member};

        return json_decode((string) json_encode($value), flags: JSON_THROW_ON_ERROR);
    });

    expect(match (new DateMembers()->json($member, $isCall)) {
        ScalarValue::String => is_string($json),
        ScalarValue::Integer => is_int($json),
        default => false,
    })->toBeTrue("{$member} gives " . get_debug_type($json));
})->with(DateMembers::known())->with(['datetime', 'immutable_date']);

it('tells no JSON of a member it does not know, such as one that gives another date', function (): void {
    expect(new DateMembers()->json('addDay', true))->toBeNull()
        ->and(new DateMembers()->json('year', true))->toBeNull()
        ->and(new DateMembers()->json('Year', false))->toBeNull()
        ->and(new DateMembers()->json('TOISO8601STRING', true))->toBe(ScalarValue::String);
});
