<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * the timestamp columns Nexus reads for App\Models\Post: the column an insert sets and the one
 * an insert and an update set, or why Nexus cannot tell. The unit test of Laravel\Timestamps
 * checks the answers; tests/Conformance creates every model Nexus reads with Eloquent, which
 * must name the same columns.
 */
dataset('timestamps', [
    'a plain model' => [['Post' => 'class Post extends Model {}'], ['created_at', 'updated_at']],
    '$timestamps turned off' => [['Post' => "class Post extends Model\n{\n    public \$timestamps = false;\n}"], [null, null]],
    '$timestamps turned off by a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    public \$timestamps = false;\n}"],
        [null, null],
    ],
    '$timestamps turned on again' => [
        ['Post' => "class Post extends Content\n{\n    public \$timestamps = true;\n}", 'Content' => "abstract class Content extends Model\n{\n    public \$timestamps = false;\n}"],
        ['created_at', 'updated_at'],
    ],
    '$timestamps from a constant' => [['Post' => "class Post extends Model\n{\n    private const bool STAMPED = false;\n\n    public \$timestamps = self::STAMPED;\n}"], [null, null]],
    '$timestamps without a default' => [['Post' => "class Post extends Model\n{\n    public \$timestamps;\n}"], [null, null]],
    'renamed columns' => [
        ['Post' => "class Post extends Model\n{\n    public const CREATED_AT = 'created';\n\n    public const UPDATED_AT = 'modified';\n}"],
        ['created', 'modified'],
    ],
    'no column for updates' => [['Post' => "class Post extends Model\n{\n    public const UPDATED_AT = null;\n}"], ['created_at', null]],
    'no column for inserts, by a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    public const CREATED_AT = null;\n}"],
        [null, 'updated_at'],
    ],
    'a column named by another constant' => [
        ['Post' => "class Post extends Model\n{\n    private const string STAMP = 'stamped_at';\n\n    public const UPDATED_AT = self::STAMP;\n}"],
        ['created_at', 'stamped_at'],
    ],
    'the #[WithoutTimestamps] attribute' => [['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\WithoutTimestamps]\nclass Post extends Model {}"], [null, null]],
    'the #[WithoutTimestamps] attribute of a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\WithoutTimestamps]\nabstract class Content extends Model {}"],
        [null, null],
    ],
    'a #[Table] attribute that turns timestamps off' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table('posts', timestamps: false)]\nclass Post extends Model {}"],
        [null, null],
    ],
    'a #[Table] attribute that says nothing of timestamps' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table('posts')]\nclass Post extends Model {}"],
        ['created_at', 'updated_at'],
    ],
    '$timestamps turned off, whatever #[Table] says' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table('posts', timestamps: true)]\nclass Post extends Model\n{\n    public \$timestamps = false;\n}"],
        [null, null],
    ],
    'a $timestamps Nexus cannot read' => [
        ['Post' => "class Post extends Model\n{\n    public \$timestamps = \\Domain\\Settings::STAMPED;\n}"],
        'app/Models/Post.php:12: Cannot read the $timestamps of App\Models\Post: Nexus reads true or false.',
    ],
    'a constant Nexus cannot read' => [
        ['Post' => "class Post extends Model\n{\n    public const UPDATED_AT = \\Domain\\Columns::UPDATED;\n}"],
        'app/Models/Post.php:12: Cannot read the constant App\Models\Post::UPDATED_AT: Nexus reads a string or null.',
    ],
    'a method that sets $timestamps' => [
        ['Post' => "class Post extends Model\n{\n    public function __construct(array \$attributes = [])\n    {\n        parent::__construct(\$attributes);\n        \$this->timestamps = false;\n    }\n}"],
        'app/Models/Post.php:15: App\Models\Post::__construct() sets the timestamps property of a model, which Nexus does not follow.',
    ],
]);
