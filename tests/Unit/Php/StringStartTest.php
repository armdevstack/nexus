<?php

declare(strict_types=1);

use Nexus\Php\PhpFileParser;
use Nexus\Php\StringStart;
use PhpParser\Node\Stmt\Expression;

it('reads the text a string starts with, as far as the source writes it', function (string $expression, string $expected): void {
    $statement = new PhpFileParser()->parseCode("<?php\n\n{$expression};\n")[0] ?? null;

    if (! $statement instanceof Expression) {
        throw new LogicException("No expression in: {$expression}");
    }

    expect(new StringStart()->of($statement->expr))->toBe($expected);
})->with([
    'a written string' => ["'emails.invoice'", 'emails.invoice'],
    'an interpolated string' => ['"emails.{$type}.html"', 'emails.'],
    'a concatenation' => ["'emails.' . \$type . '.html'", 'emails.'],
    'a format' => ["sprintf('emails.%s.html', \$type)", 'emails.'],
    'a format with an escaped percent' => ["vsprintf('rates.100%%.%s', \$parts)", 'rates.100%.'],
    'a string that starts at runtime' => ['"{$type}.html"', ''],
    'a variable' => ['$view', ''],
    'a call' => ['$this->view()', ''],
]);
