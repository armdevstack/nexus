<?php

declare(strict_types=1);

use Nexus\Php\Ast;

/**
 * @param array<string, string> $sources as modelFiles() takes them
 *
 * @return string|null the accessor of the attribute of App\Models\Post, where it receives the
 *                     value and what it declares for it
 */
function describeAccessor(array $sources, string $attribute): ?string
{
    $accessor = findAccessor($sources, $attribute);

    return match (true) {
        $accessor === null => null,
        $accessor->doubt !== null => "{$accessor->method} at {$accessor->location}: {$accessor->doubt}",
        default => "{$accessor->method} at {$accessor->location}: " . ($accessor->valueType ?? 'untyped') . ($accessor->rejectsNull ? ', rejects null' : ', takes null'),
    };
}

it('finds the accessor Eloquent calls to read an attribute', function (array $sources, string $attribute, ?string $expected): void {
    expect(describeAccessor($sources, $attribute))->toBe($expected);
})->with('accessors');

it('keeps the type the getter of the accessor declares it returns', function (string $model, ?string $returns): void {
    $accessor = findAccessor(['Post' => $model], 'summary');
    $type = $accessor?->returns;

    expect($type === null ? null : Ast::typeText($type))->toBe($returns);
})->with([
    'a get...Attribute() method' => ["class Post extends Model\n{\n    public function getSummaryAttribute(string \$value): string\n    {\n        return \$value;\n    }\n}", 'string'],
    'a get...Attribute() method that declares none' => ["class Post extends Model\n{\n    public function getSummaryAttribute(\$value)\n    {\n        return \$value;\n    }\n}", null],
    'an arrow function getter' => ["class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(get: fn (?string \$value): ?int => strlen((string) \$value));\n    }\n}", '?int'],
    'a closure getter of a class' => ["class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::get(function (\$value): \\Carbon\\Carbon {\n            return \\Carbon\\Carbon::parse(\$value);\n        });\n    }\n}", 'Carbon'],
    'a getter that declares none' => ["class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(get: fn (\$value) => ucfirst(\$value));\n    }\n}", null],
]);
