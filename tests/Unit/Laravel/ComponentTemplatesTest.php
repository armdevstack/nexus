<?php

declare(strict_types=1);

use Nexus\Laravel\ComponentTemplates;
use Nexus\Php\PhpFileParser;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;

/**
 * The templates of each method of the code, as "method: text:line".
 *
 * @return list<string>
 */
function componentTemplatesIn(string $code): array
{
    $templates = [];

    foreach (new NodeFinder()->findInstanceOf(new PhpFileParser()->parseCode($code), ClassMethod::class) as $method) {
        foreach (new ComponentTemplates()->of($method) as $template) {
            $templates[] = "{$method->name}: {$template->text}:{$template->line}";
        }
    }

    return $templates;
}

it('reads the strings render() returns, and tells of the code that it may hold them', function (string $code, array $templates): void {
    expect(componentTemplatesIn($code))->toBe($templates)
        ->and(new ComponentTemplates()->mayHold($code))->toBeTrue();
})->with([
    'a view name' => ["<?php\n\nclass Alert\n{\n    public function render()\n    {\n        return 'components.alert';\n    }\n}\n", ['render: components.alert:7']],
    'a method named in another case' => ["<?php\n\nclass Alert\n{\n    public function Render()\n    {\n        return '<div></div>';\n    }\n}\n", ['Render: <div></div>:7']],
    'a heredoc' => ["<?php\n\nclass Alert\n{\n    public function render()\n    {\n        return <<<'BLADE'\n            <div></div>\n            BLADE;\n    }\n}\n", ['render: <div></div>:8']],
]);

it('reads no template from another method, and tells that code without render() holds none', function (): void {
    $code = "<?php\n\nclass Alert\n{\n    public function template()\n    {\n        return 'components.alert';\n    }\n}\n";

    expect(componentTemplatesIn($code))->toBe([])
        ->and(new ComponentTemplates()->mayHold($code))->toBeFalse();
});
