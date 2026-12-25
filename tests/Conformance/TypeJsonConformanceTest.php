<?php

declare(strict_types=1);

use Nexus\Laravel\UnknownValue;

it('tells the JSON PHP writes for a value of a declared type', function (string $type, string $value): void {
    $json = typeJsonOf($type, $value);
    $post = conformanceModel(typeJsonFiles($type, $value), 'TypeJson');
    $returned = $post->value();

    // Where Nexus cannot tell, there is nothing to compare: a pure enum, for one, json_encode() cannot write.
    if ($json instanceof UnknownValue) {
        expect($returned)->not->toBeNull();

        return;
    }

    $written = json_decode(json_encode($returned, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);

    expect(jsonConforms($json, $written))->toBeTrue('PHP writes ' . json_encode($returned) . ", Nexus says {$json->key()}.");
})->with('type json');
