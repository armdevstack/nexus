<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/**
 * What the TypeScript compiler says of the module, checked strictly without writing anything:
 * nothing where it compiles.
 *
 * @param string $tsc the compiler, as NEXUS_TEST_TSC names it
 */
function typeScriptErrors(string $tsc, string $module): string
{
    $root = temporaryDirectory();
    file_put_contents("{$root}/contract.ts", $module);

    try {
        $compiler = new Process([$tsc, '--noEmit', '--strict', '--target', 'es2022', '--module', 'esnext', 'contract.ts'], $root);
        $compiler->run();

        return $compiler->isSuccessful() ? '' : $compiler->getOutput() . $compiler->getErrorOutput();
    } finally {
        removeDirectory($root);
    }
}

it('types in TypeScript the JSON real resources give', function (): void {
    $tsc = getenv('NEXUS_TEST_TSC');

    if (!is_string($tsc) || $tsc === '') {
        $this->markTestSkipped('Set NEXUS_TEST_TSC to the tsc of TypeScript to compile the JSON against the contract.');
    }

    $contract = runContract(['--format' => 'typescript'])->getDisplay();
    $values = [];

    foreach (contractJsonForReal() as $class => $each) {
        foreach ($each as $one) {
            $values[] = 'export const json' . count($values) . ': ' . substr((string) strrchr($class, '\\'), 1) . ' = ' . json_encode($one) . ';';
        }
    }

    expect($values)->toHaveCount(4)
        ->and(typeScriptErrors($tsc, $contract . implode("\n", $values) . "\n"))->toBe('')
        // The compiler does check: a field of the wrong type and a field the type lacks fail.
        ->and(typeScriptErrors($tsc, $contract . "export const wrongType: CommentResource = {\"id\": \"one\"};\nexport const extraField: CommentResource = {\"id\": 1, \"extra\": 1};\n"))
        ->toContain('TS2322', 'TS2353');
});
