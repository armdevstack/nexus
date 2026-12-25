<?php

declare(strict_types=1);

use Nexus\Php\PhpFileParser;
use Nexus\Php\VariableWrites;
use PhpParser\Node;
use PhpParser\PrettyPrinter\Standard;

/**
 * @return list<string>|null each node of the code that may write to the variable, printed;
 *                           null when any variable may change
 */
function writingVariable(string $code, string $variable): ?array
{
    $writes = new VariableWrites()->writing(new PhpFileParser()->parseCode("<?php\n\n{$code}\n"), $variable);

    return $writes === null ? null : array_map(static fn(Node $node): string => $node instanceof Node\Expr ? new Standard()->prettyPrintExpr($node) : $node->getType(), $writes);
}

it('names the variables code may change', function (): void {
    $code = new PhpFileParser()->parseCode("<?php\n\n\$data = [];\n\$data['id'] = 1;\n\$count++;\nsort(\$items);\nforeach (\$rows as \$key => \$row) {}\n");

    expect(new VariableWrites()->in($code))->toBe(['data', 'count', 'items', 'key', 'row']);
});

it('finds the code that may write to one variable, in source order', function (): void {
    expect(writingVariable(<<<'PHP'
        $data = ['id' => $this->id];
        $other = [];
        $data['title'] = $this->title;
        $data[] = 'last';
        unset($data['id']);
        array_push($data, 'pushed');
        $data['meta']['seen'] = true;
        $copy = $data;
        PHP, 'data'))->toBe([
        '$data = [\'id\' => $this->id]',
        '$data[\'title\'] = $this->title',
        '$data[] = \'last\'',
        'Stmt_Unset',
        '\\array_push($data, \'pushed\')',
        '$data[\'meta\'][\'seen\'] = \\true',
    ]);
});

it('tells when code may write to any variable', function (): void {
    expect(writingVariable("\$data = [];\nextract(\$input);", 'data'))->toBeNull()
        ->and(writingVariable("\$data = [];\n\$\$name = 1;", 'data'))->toBeNull();
});
