<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * the soft delete column Nexus reads for App\Models\Post, null for a model that does not soft
 * delete, or why Nexus cannot tell. The unit test of Laravel\SoftDeletes checks the answers;
 * tests/Conformance creates every model Nexus reads with Eloquent, which must name the same
 * column.
 */
dataset('soft deletes', [
    'a plain model' => [['Post' => 'class Post extends Model {}'], null],
    'the SoftDeletes trait' => [['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"], 'deleted_at'],
    'the trait of a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"],
        'deleted_at',
    ],
    'the trait through a trait of the project' => [
        ['Post' => "class Post extends Model\n{\n    use Archives;\n}", 'Archives' => "trait Archives\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"],
        'deleted_at',
    ],
    'a column the model names' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    public const DELETED_AT = 'archived_at';\n}"],
        'archived_at',
    ],
    'a column a parent names' => [
        ['Post' => "class Post extends Content\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}", 'Content' => "abstract class Content extends Model\n{\n    public const DELETED_AT = 'removed_at';\n}"],
        'removed_at',
    ],
    'a constant without the trait' => [['Post' => "class Post extends Model\n{\n    public const DELETED_AT = 'archived_at';\n}"], null],
    'a constant Nexus cannot read' => [
        ['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n    public const DELETED_AT = \\Domain\\Columns::DELETED;\n}"],
        'doubt at app/Models/Post.php:14: Cannot read the constant App\Models\Post::DELETED_AT: Nexus reads a string.',
    ],
]);
