<?php

declare(strict_types=1);

it('gives JSON of the contract Nexus reads from the resources', function (): void {
    $contract = readApiContract();
    $json = contractJsonForReal();

    expect(array_map(count(...), $json))->toBe(['App\Models\PostResource' => 2, 'App\Models\NoteResource' => 2])
        ->and($json['App\Models\NoteResource'][1])->toBe([]);

    foreach ($json as $class => $each) {
        $resource = $contract->resources[$class] ?? throw new LogicException("No contract of {$class}.");

        foreach ($each as $one) {
            expect(jsonConforms($resource->value, $one, $contract->resources))->toBeTrue("{$class}: " . json_encode($one));
        }
    }
});
