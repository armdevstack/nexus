<?php

declare(strict_types=1);

use Nexus\Api\TypedValue;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnknownValue;

it('joins values with the doubts of each, each once', function (): void {
    $cast = new Doubt('Nexus cannot tell the JSON the cast array gives.', new SourceLocation('app/Models/Post.php', 14));
    $table = new Doubt('No migration creates the table of App\Models\Post.');
    $value = TypedValue::either(
        new TypedValue(ScalarValue::String),
        new TypedValue(new UnknownValue(), [$cast]),
        new TypedValue(ScalarValue::Null, [new Doubt($cast->reason, $cast->location), $table]),
    )->withDoubts($table);

    expect([$value->value->key(), $value->doubts])->toBe(['unknown', [$cast, $table]]);
});

it('keeps a value without doubts certain', function (): void {
    $value = TypedValue::either(new TypedValue(ScalarValue::String), new TypedValue(ScalarValue::Null));

    expect([$value->value->key(), $value->doubts])->toBe(['string | null', []]);
});
