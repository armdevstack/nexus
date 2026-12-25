<?php

declare(strict_types=1);

it('gives the key the cast getCasts() gives it', function (array $sources, ?string $type, bool $doubted): void {
    $cast = readKeyCast($sources);

    expect([$cast->type, $cast->doubt !== null])->toBe([$type, $doubted]);
})->with('key casts');

it('says why it doubts the cast of the key', function (array $sources, string $expected): void {
    $doubt = readKeyCast($sources)->doubt;

    expect("{$doubt?->location}: {$doubt?->reason}")->toBe($expected);
})->with([
    'uniqueIds() of the model' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasUlids;\n\n    public function uniqueIds(): array\n    {\n        return ['code'];\n    }\n}"],
        'app/Models/Post.php:14: App\Models\Post::uniqueIds(), which Nexus does not run, decides whether the model increments its key.',
    ],
    'an incrementing of #[Table] Nexus does not read' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table(incrementing: PHP_INT_SIZE > 4)]\nclass Post extends Model {}"],
        'app/Models/Post.php:10: Cannot read the incrementing of the #[Table] attribute of App\Models\Post: Nexus reads true or false.',
    ],
    '$incrementing Nexus does not read' => [
        ['Post' => "class Post extends Model\n{\n    public \$incrementing = PHP_INT_SIZE > 4;\n}"],
        'app/Models/Post.php:12: Cannot read the $incrementing of App\Models\Post: Nexus reads true or false.',
    ],
    'a method that sets $incrementing' => [
        ['Post' => "class Post extends Model\n{\n    public function useUuids(): void\n    {\n        \$this->incrementing = false;\n    }\n}"],
        'app/Models/Post.php:14: App\Models\Post::useUuids() sets the incrementing property of a model, which Nexus does not follow.',
    ],
    'getKeyType() of the model' => [
        ['Post' => "class Post extends Model\n{\n    public function getKeyType(): string\n    {\n        return 'string';\n    }\n}"],
        'app/Models/Post.php:12: App\Models\Post::getKeyType(), which Nexus does not run, decides the key of the model.',
    ],
]);
