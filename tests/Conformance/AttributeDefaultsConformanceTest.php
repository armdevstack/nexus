<?php

declare(strict_types=1);

it('reads the attributes a new model starts with in Eloquent', function (array $sources, array|string $expected): void {
    $defaults = readAttributeDefaults($sources);

    // Where Nexus cannot tell, it says so instead; there is nothing to compare.
    if ($defaults->doubt !== null) {
        expect($expected)->toBeString();

        return;
    }

    $eloquent = array_map(strval(...), array_keys(conformanceModel($sources, 'AttributeDefaults')->getAttributes()));
    sort($eloquent, SORT_STRING);
    $read = array_map(strval(...), array_keys($defaults->names));
    sort($read, SORT_STRING);

    expect($read)->toBe($eloquent);
})->with('attribute defaults');

it('reads the attributes defaults() gives a new model in Eloquent', function (array $sources, array|string $expected): void {
    $defaults = readDefaultsMethod($sources);

    // Where Nexus cannot tell, it says so instead; there is nothing to compare.
    if ($defaults->doubt !== null) {
        expect($expected)->toBeString();

        return;
    }

    $eloquent = array_map(strval(...), array_keys(conformanceModel($sources, 'DefaultsMethod')->getAttributes()));
    sort($eloquent, SORT_STRING);
    $read = array_map(strval(...), array_keys($defaults->names));
    sort($read, SORT_STRING);

    expect($read)->toBe($eloquent);
})->with('defaults method');
