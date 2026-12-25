<?php

declare(strict_types=1);

use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;

it('refuses a file nested deeper than the limit', function (string $code): void {
    expect(static fn() => new PhpFileParser()->parseCode("<?php\n\n{$code}"))->toThrow(
        UnparsableFile::class,
        'The code nests more than 5,000 levels deep here; Nexus does not read the file, so that PHP cannot crash on it.',
    );
})->with([
    'a chain of operators' => 'return ' . str_repeat("'a' . ", 6_000) . "'a';",
    'nested calls' => 'return ' . str_repeat('f(', 6_000) . '1' . str_repeat(')', 6_000) . ';',
    'a chain broken up by closures' => 'return ' . str_repeat("'a' . function () {} . ", 6_000) . "'a';",
    'a chain of indexes' => 'return $a' . str_repeat('[0]', 6_000) . ';',
]);

it('survives a syntax error in code nested deep enough to crash PHP', function (string $code, string $error): void {
    $parser = new PhpFileParser();

    expect(static fn() => $parser->parseCode("<?php\n\n{$code}"))
        ->toThrow(UnparsableFile::class, "PHP syntax error: {$error}")
        ->and($parser->parseCode("<?php\n\necho 1;"))->toHaveCount(1);
})->with([
    'casts' => ['return ' . str_repeat('(int) ', 100_000) . '1 ];', "Syntax error, unexpected ']', expecting ';'"],
    'calls on calls' => ['return f' . str_repeat('()', 100_000) . ' ];', "Syntax error, unexpected ']', expecting ';'"],
    'an error raised on a node' => [
        'class self { function f() { return ' . str_repeat('(int) ', 100_000) . '1; } }',
        "Cannot use 'self' as class name as it is reserved",
    ],
    'an error raised after the parse' => [
        '$x = [1, , 2]; return ' . str_repeat('(int) ', 100_000) . '1;',
        'Cannot use empty array elements in arrays',
    ],
]);

it('survives a compile error ahead of code nested deep enough to crash PHP', function (): void {
    $code = "<?php\n\nuse App\\A\\Post;\nuse App\\B\\Post;\n\nreturn " . str_repeat('(int) ', 100_000) . '1;';

    expect(static fn() => new PhpFileParser()->parseCode($code))->toThrow(
        UnparsableFile::class,
        'PHP compile error: Cannot use App\\B\\Post as Post because the name is already in use',
    );
});

it('reads a long file that nests little', function (): void {
    $entries = implode(",\n", array_map(static fn(int $i): string => "'key{$i}' => self::A | self::B . 'x'", range(1, 20_000)));
    $methods = implode("\n", array_map(static fn(int $i): string => "public function m{$i}(?int \$a = 1): ?string { return \$a > 0 ? 'a' : null; }", range(1, 3_000)));

    expect(new PhpFileParser()->parseCode("<?php\n\nclass Big\n{\n    const MAP = [{$entries}];\n\n{$methods}\n}\n"))->toHaveCount(1);
});
