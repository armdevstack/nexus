<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * the attributes Nexus reads a default for in the `defaults()` of App\Models\Post, each with
 * the class that gives it and the line, or why Nexus cannot tell. The unit test of
 * Laravel\AttributeDefaults checks the answers; tests/Conformance creates every model Nexus
 * reads with Eloquent and requires a new one to hold the same attributes.
 */
dataset('defaults method', [
    'defaults() with HasDefaultAttributes' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n\n    protected function defaults(): array\n    {\n        return [\n            'status' => 'draft',\n            'views' => 0,\n        ];\n    }\n}"],
        ['status by App\\Models\\Post at app/Models/Post.php:17', 'views by App\\Models\\Post at app/Models/Post.php:18'],
    ],
    'defaults() without HasDefaultAttributes, which Eloquent does not call' => [
        ['Post' => "class Post extends Model\n{\n    protected function defaults(): array\n    {\n        return ['status' => 'draft'];\n    }\n}"],
        [],
    ],
    'HasDefaultAttributes on a parent' => [
        [
            'Post' => "class Post extends Content\n{\n    protected function defaults(): array\n    {\n        return ['status' => 'draft'];\n    }\n}",
            'Content' => "abstract class Content extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n}",
        ],
        ['status by App\\Models\\Post at app/Models/Post.php:14'],
    ],
    'HasDefaultAttributes through a trait of the project' => [
        [
            'Post' => "class Post extends Model\n{\n    use HasStatus;\n}",
            'HasStatus' => "trait HasStatus\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n\n    protected function defaults(): array\n    {\n        return ['status' => 'draft'];\n    }\n}",
        ],
        ['status by App\\Models\\HasStatus at app/Models/HasStatus.php:16'],
    ],
    'the defaults() of the trait itself' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n}"],
        [],
    ],
    'keys from constants' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n\n    public const string STATUS = 'status';\n\n    protected function defaults(): array\n    {\n        return [self::STATUS => 'draft'];\n    }\n}"],
        ['status by App\\Models\\Post at app/Models/Post.php:18'],
    ],
    'a return that depends on the run' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasDefaultAttributes;\n\n    protected function defaults(): array\n    {\n        if (app()->isLocal()) {\n            return [];\n        }\n\n        return ['status' => 'draft'];\n    }\n}"],
        'doubt at app/Models/Post.php:14: Cannot read what App\\Models\\Post::defaults() returns: Nexus reads a method whose only return, at its end, gives an array with string keys.',
    ],
]);
