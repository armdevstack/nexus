<?php

declare(strict_types=1);

/**
 * The tables of the attribute cases: users, posts with a column of each kind the cases read,
 * timestamps and soft deletes, and comments of a post.
 */
const ATTRIBUTE_JSON_SCHEMA = <<<'PHP'
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('name');
            });
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable();
                $table->string('title');
                $table->text('summary')->nullable();
                $table->boolean('published');
                $table->decimal('price', 8, 2)->nullable();
                $table->integer('views');
                $table->json('options')->nullable();
                $table->string('status')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
            Schema::create('comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id');
            });
    PHP;

/**
 * The models of the attribute cases, as modelFiles() takes them: a Post that casts, has an
 * accessor of each kind and two relations.
 */
const ATTRIBUTE_JSON_MODELS = [
    'User' => 'class User extends Model {}',
    'Comment' => 'class Comment extends Model {}',
    'Status' => "enum Status: string\n{\n    case Draft = 'draft';\n}",
    'Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n\n"
        . "    protected \$casts = ['published' => 'boolean', 'options' => 'array', 'status' => Status::class];\n\n"
        . "    public function author(): BelongsTo\n    {\n        return \$this->belongsTo(User::class, 'user_id');\n    }\n\n"
        . "    public function comments(): \\Illuminate\\Database\\Eloquent\\Relations\\HasMany\n    {\n        return \$this->hasMany(Comment::class);\n    }\n\n"
        . "    public function getExcerptAttribute()\n    {\n        return substr(\$this->summary ?? '', 0, 10);\n    }\n\n"
        . "    protected function headline(): Attribute\n    {\n        return Attribute::make(get: fn (): string => strtoupper(\$this->title));\n    }\n}",
];

/**
 * A config/database.php whose default connection is SQLite, as the conformance test runs.
 */
const ATTRIBUTE_JSON_CONFIG = "<?php\n\nreturn [\n    'default' => 'sqlite',\n\n    'connections' => [\n        'sqlite' => ['driver' => 'sqlite'],\n    ],\n];\n";

/*
 * Each attribute of App\Models\Post, with the JSON Nexus says it gives and whether Nexus
 * doubts it. The unit test of Api\AttributeJson checks the answers; tests/Conformance reads
 * every attribute of rows of the tables through Eloquent and json_encode().
 */
dataset('attribute json', [
    'the key, cast to its type' => ['id', 'integer', false],
    'a nullable column' => ['user_id', 'integer | null', false],
    'a column' => ['title', 'string', false],
    'a nullable text column' => ['summary', 'string | null', false],
    'a cast' => ['published', 'boolean', false],
    'a decimal column, a number on SQLite' => ['price', 'number | null', false],
    'an integer column' => ['views', 'integer', false],
    'a cast Nexus cannot tell' => ['options', 'unknown', true],
    'a cast of a nullable column to an enum' => ['status', 'string | null', false],
    'a timestamp, a date' => ['created_at', 'string | null', false],
    'the soft delete column, which SoftDeletes casts' => ['deleted_at', 'string | null', false],
    'an accessor that declares its type' => ['headline', 'string', false],
    'an accessor that declares none' => ['excerpt', 'unknown', true],
    'a relation to one model' => ['author', '{...} | null', false],
    'a relation to many' => ['comments', 'list of {...}', false],
    'an attribute the model lacks' => ['missing', 'null', false],
]);
