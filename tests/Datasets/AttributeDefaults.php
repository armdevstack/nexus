<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * the attributes Nexus reads a default for in the `$attributes` of App\Models\Post, each with
 * the class that gives it and the line, or why Nexus cannot tell. The unit test of
 * Laravel\PropertyAttributes checks the answers; tests/Conformance creates every model Nexus
 * reads with Eloquent and requires a new one to hold the same attributes.
 */
dataset('attribute defaults', [
    'an $attributes property' => [
        ['Post' => "class Post extends Model\n{\n    protected \$attributes = [\n        'status' => 'draft',\n        'views' => 0,\n    ];\n}"],
        ['status by App\Models\Post at app/Models/Post.php:13', 'views by App\Models\Post at app/Models/Post.php:14'],
    ],
    'no $attributes property' => [
        ['Post' => 'class Post extends Model {}'],
        [],
    ],
    'the $attributes of a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    protected \$attributes = ['status' => 'draft'];\n}"],
        ['status by App\Models\Content at app/Models/Content.php:12'],
    ],
    'keys from constants' => [
        ['Post' => "class Post extends Model\n{\n    public const string STATUS = 'status';\n\n    protected \$attributes = [self::STATUS => 'draft'];\n}"],
        ['status by App\Models\Post at app/Models/Post.php:14'],
    ],
    'an array from a constant' => [
        ['Post' => "class Post extends Model\n{\n    private const array DEFAULTS = ['status' => 'draft'];\n\n    protected \$attributes = self::DEFAULTS;\n}"],
        ['status by App\Models\Post at app/Models/Post.php:14'],
    ],
    'a constant spread into $attributes' => [
        ['Post' => "class Post extends Model\n{\n    private const array DEFAULTS = ['status' => 'draft'];\n\n    protected \$attributes = [\n        ...self::DEFAULTS,\n        'views' => 0,\n    ];\n}"],
        ['status by App\Models\Post at app/Models/Post.php:15', 'views by App\Models\Post at app/Models/Post.php:16'],
    ],
    'a key Nexus cannot read' => [
        ['Post' => "class Post extends Model\n{\n    protected \$attributes = [\\Domain\\Columns::STATUS => 'draft'];\n}"],
        'doubt at app/Models/Post.php:12: Cannot read the $attributes of App\Models\Post: Nexus reads an array with string keys.',
    ],
]);
