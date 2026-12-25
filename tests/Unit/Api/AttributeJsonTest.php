<?php

declare(strict_types=1);

it('tells the JSON an attribute of a model gives', function (string $attribute, string $json, bool $doubted): void {
    $value = readAttributeJson($attribute);

    expect([$value->value->key(), $value->doubts !== []])->toBe([$json, $doubted]);
})->with('attribute json');

it('says why it cannot tell the JSON of an attribute', function (string $attribute, string $expected): void {
    $doubt = readAttributeJson($attribute)->doubts[0] ?? null;

    expect("{$doubt?->location}: {$doubt?->reason}")->toBe($expected);
})->with([
    'a cast Nexus cannot tell' => ['options', 'app/Models/Post.php:14: Nexus cannot tell the JSON the cast array gives.'],
    'an accessor that declares no type' => ['excerpt', 'app/Models/Post.php:26: App\Models\Post::getExcerptAttribute() declares no type for the value it returns, so Nexus cannot tell its JSON.'],
]);
