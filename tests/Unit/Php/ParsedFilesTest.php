<?php

declare(strict_types=1);

use Nexus\Php\ParsedCode;
use Nexus\Php\ParsedFiles;
use Nexus\Php\PhpFileParser;

it('parses the same code once, and a changed code anew', function (): void {
    $parsed = new ParsedFiles();
    $parses = 0;
    $parse = static function (string $code) use (&$parses): ParsedCode {
        $parses++;

        return new PhpFileParser()->parsed($code);
    };

    $first = $parsed->parsed("<?php\n\nclass Post {}\n", $parse);
    $again = $parsed->parsed("<?php\n\nclass Post {}\n", $parse);
    $parsed->parsed("<?php\n\nclass Page {}\n", $parse);

    expect($again)->toBe($first)
        ->and($parses)->toBe(2);
});

it('keeps a bounded number of trees, the least lately used going first', function (): void {
    $parsed = new ParsedFiles();
    $parses = 0;
    $parse = static function (string $code) use (&$parses): ParsedCode {
        $parses++;

        return new PhpFileParser()->parsed($code);
    };

    foreach (range(0, 128) as $index) {
        $parsed->parsed("<?php\n\nclass C{$index} {}\n", $parse);
    }

    $parsed->parsed("<?php\n\nclass C128 {}\n", $parse);
    $parsed->parsed("<?php\n\nclass C0 {}\n", $parse);

    expect($parses)->toBe(130);
});

it('parses code too large to keep each time', function (): void {
    $parsed = new ParsedFiles();
    $parses = 0;
    $code = "<?php\n\n// " . str_repeat('x', 600 * 1024) . "\nclass Post {}\n";
    $parse = static function (string $code) use (&$parses): ParsedCode {
        $parses++;

        return new PhpFileParser()->parsed($code);
    };

    $parsed->parsed($code, $parse);
    $parsed->parsed($code, $parse);

    expect($parses)->toBe(2);
});
