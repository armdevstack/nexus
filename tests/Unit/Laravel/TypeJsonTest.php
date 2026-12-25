<?php

declare(strict_types=1);

it('tells the JSON of a value of a declared type', function (string $type, string $value, string $json): void {
    expect(typeJsonOf($type, $value)->key())->toBe($json);
})->with('type json');
