<?php

declare(strict_types=1);

/**
 * users with a uuid, posts with user_id, whose editor_id a later migration renames to
 * reviewer_id, comments with post_id, and logs, which a statement Nexus does not replay may
 * change.
 */
const RELATION_KEYS_SCHEMA = <<<'PHP'
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->nullable();
            });
            Schema::create('posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable();
                $table->foreignId('editor_id')->nullable();
            });
            Schema::create('comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->nullable();
            });
            Schema::table('posts', function (Blueprint $table) {
                $table->renameColumn('editor_id', 'reviewer_id');
            });
            Schema::create('logs', function (Blueprint $table) {
                $table->id();
            });
            DB::statement('ALTER TABLE logs ADD COLUMN post_id INTEGER NULL');
    PHP;

/**
 * Runs the relation key check on a project of {@see RELATION_KEYS_SCHEMA}, the models User,
 * Comment and Log, and a Post of the relations.
 *
 * @param string $relations the methods of Post, as code
 * @param array<string, string> $models other models, as modelFiles() takes them, over the
 *                                      defaults
 *
 * @return list<string> as checkProject() gives them
 */
function checkRelationKeys(string $relations, array $models = []): array
{
    return checkProject(RELATION_KEYS_SCHEMA, [
        'Post' => "class Post extends Model\n{\n{$relations}\n}",
        'User' => 'class User extends Model {}',
        'Comment' => 'class Comment extends Model {}',
        'Log' => 'class Log extends Model {}',
        ...$models,
    ], 'missing-relation-key-column');
}

it('finds the keys of a relation the table that holds them lacks', function (): void {
    expect(checkRelationKeys(<<<'PHP'
            public function user()
            {
                return $this->belongsTo(User::class);
            }

            public function author()
            {
                return $this->belongsTo(User::class);
            }

            public function editor()
            {
                return $this->belongsTo(User::class);
            }

            public function owner()
            {
                return $this->belongsTo(User::class, 'user_id', 'code');
            }

            public function comments()
            {
                return $this->hasMany(Comment::class);
            }

            public function notes()
            {
                return $this->hasMany(Comment::class, 'article_id');
            }
        PHP))->toBe([
        'app/Models/Post.php:17: posts has no column author_id, but App\Models\Post::author() takes its foreign key from it: '
            . 'Eloquent reads the key as null, so the relation finds nothing. (database/migrations/2025_01_01_000000_create_tables.php:13)',
        'app/Models/Post.php:22: posts.editor_id is renamed to reviewer_id, but App\Models\Post::editor() takes its foreign key from it: '
            . 'Eloquent reads the key as null, so the relation finds nothing. (database/migrations/2025_01_01_000000_create_tables.php:23)',
        'app/Models/Post.php:27: users has no column code, but App\Models\Post::owner() names it as its owner key: '
            . 'the query of the relation fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:9)',
        'app/Models/Post.php:37: comments has no column article_id, but App\Models\Post::notes() names it as its foreign key: '
            . 'the query of the relation fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:18)',
    ]);
});

it('finds nothing where the tables have the keys, or Nexus does not know the table', function (string $relations): void {
    expect(checkRelationKeys($relations))->toBe([]);
})->with([
    'keys by convention' => ["    public function user()\n    {\n        return \$this->belongsTo(User::class);\n    }"],
    'keys passed' => ["    public function reviewer()\n    {\n        return \$this->belongsTo(User::class, 'reviewer_id', 'uuid');\n    }"],
    'hasOne()' => ["    public function latestComment()\n    {\n        return \$this->hasOne(Comment::class)->latestOfMany();\n    }"],
    'a model whose table no migration creates' => ["    public function tags()\n    {\n        return \$this->hasMany(Tag::class);\n    }"],
    'a model outside the project' => ["    public function role()\n    {\n        return \$this->belongsTo(\\Spatie\\Permission\\Models\\Role::class, 'user_id');\n    }"],
    'a relation whose keys Nexus does not read' => ["    public function users()\n    {\n        return \$this->belongsToMany(User::class);\n    }"],
]);

it('notes a missing key where Nexus cannot tell that the relation breaks', function (string $relations, array $models, array $notices): void {
    expect(checkRelationKeys($relations, $models))->toBe($notices);
})->with([
    'a table changed by SQL Nexus does not replay' => [
        "    public function logs()\n    {\n        return \$this->hasMany(Log::class);\n    }",
        [],
        ['missing-relation-key-column app/Models/Log.php:10: logs.post_id is not checked in App\Models\Post::logs(). Nexus could not read every change the migrations make to logs, '
            . 'at database/migrations/2025_01_01_000000_create_tables.php:28 for one, so the table may have columns it does not know.'],
    ],
    'a key Nexus cannot read' => [
        "    public function user()\n    {\n        return \$this->belongsTo(User::class, config('blog.user_key'));\n    }",
        [],
        ['missing-relation-key-column app/Models/Post.php:12: the foreign key is not checked in App\Models\Post::user(). '
            . 'Nexus cannot tell the foreign key App\Models\Post::user() passes: the source does not spell it out as a string.'],
    ],
    'an accessor of the key' => [
        "    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n\n    public function getAuthorIdAttribute(): ?int\n    {\n        return \$this->user_id;\n    }",
        [],
        ['missing-relation-key-column app/Models/Post.php:17: posts.author_id is not checked in App\Models\Post::author(). '
            . 'An accessor gives App\Models\Post the attribute author_id, which Nexus does not run.'],
    ],
    'a builder of the model' => [
        "    protected static string \$builder = PostBuilder::class;\n\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }",
        [],
        ['missing-relation-key-column app/Models/Post.php:12: posts.author_id is not checked in App\Models\Post::author(). '
            . 'App\Models\Post gives its query a builder of its own, which may join other tables and give a model their columns; Nexus does not follow it.'],
    ],
    'a global scope a boot method adds' => [
        "    protected static function booted(): void\n    {\n        static::addGlobalScope('joined', fn (\$query) => \$query);\n    }\n\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }",
        [],
        ['missing-relation-key-column app/Models/Post.php:12: posts.author_id is not checked in App\Models\Post::author(). '
            . 'App\Models\Post::booted() adds a global scope to the query of App\Models\Post, which may join other tables and give a model their columns; Nexus does not follow it.'],
    ],
    'global scopes in #[ScopedBy] of a parent' => [
        "    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }",
        ['Post' => "class Post extends Record\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'Record' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\ScopedBy(Joined::class)]\nabstract class Record extends Model {}"],
        ['missing-relation-key-column app/Models/Record.php:10: posts.author_id is not checked in App\Models\Post::author(). '
            . 'App\Models\Record adds global scopes to its query with #[ScopedBy], which may join other tables and give a model their columns; Nexus does not follow them.'],
    ],
]);

it('reports a key the query of the relation names even when the related model joins other tables', function (): void {
    expect(checkRelationKeys(
        "    public function notes()\n    {\n        return \$this->hasMany(Comment::class, 'article_id');\n    }",
        ['Comment' => "class Comment extends Model\n{\n    protected static string \$builder = CommentBuilder::class;\n}"],
    ))->toBe([
        'app/Models/Post.php:12: comments has no column article_id, but App\Models\Post::notes() names it as its foreign key: '
            . 'the query of the relation fails on the missing column. (database/migrations/2025_01_01_000000_create_tables.php:18)',
    ]);
});
