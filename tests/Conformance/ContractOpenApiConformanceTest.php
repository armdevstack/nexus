<?php

declare(strict_types=1);

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

it('describes in OpenAPI the JSON real resources give', function (): void {
    $document = json_decode(runContract(['--format' => 'openapi'])->getDisplay(), flags: JSON_THROW_ON_ERROR);
    $validator = new Validator();
    $validator->resolver()?->registerRaw($document, 'https://contract.nexus.test/openapi.json');

    foreach (contractJsonForReal() as $class => $each) {
        $schema = 'https://contract.nexus.test/openapi.json#/components/schemas/' . strtr($class, '\\', '.');

        foreach ($each as $one) {
            $error = $validator->validate($one, $schema)->error();

            expect($error)->toBeNull($error === null ? '' : json_encode(new ErrorFormatter()->format($error)) . " for {$class}: " . json_encode($one));
        }
    }
});
