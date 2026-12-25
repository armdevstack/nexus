<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with a
 * relation method of App\Models\Post, the keys Nexus reads for it, null where it doubts one,
 * and the keys the relation the installed Eloquent makes gives. The unit test of
 * Laravel\RelationKeys checks the answers; tests/Conformance loads every model into Eloquent
 * and asks the relation for its keys.
 */
dataset('relation keys', [
    'belongsTo(), by the name of the relation' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => 'author_id', 'owner key' => 'id'],
        ['foreign key' => 'author_id', 'owner key' => 'id'],
    ],
    'a relation named in camel case' => [
        ['Post' => "class Post extends Model\n{\n    public function createdBy()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => 'class User extends Model {}'],
        'createdBy',
        ['foreign key' => 'created_by_id', 'owner key' => 'id'],
        ['foreign key' => 'created_by_id', 'owner key' => 'id'],
    ],
    'keys passed' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class, 'written_by', 'uuid');\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => 'written_by', 'owner key' => 'uuid'],
        ['foreign key' => 'written_by', 'owner key' => 'uuid'],
    ],
    'an owner key passed by name' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class, ownerKey: 'uuid');\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => 'author_id', 'owner key' => 'uuid'],
        ['foreign key' => 'author_id', 'owner key' => 'uuid'],
    ],
    'a relation name passed' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class, null, null, 'writer');\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => 'writer_id', 'owner key' => 'id'],
        ['foreign key' => 'writer_id', 'owner key' => 'id'],
    ],
    'an owner key PHP takes for false' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class, 'user_id', '0');\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => 'user_id', 'owner key' => 'id'],
        ['foreign key' => 'user_id', 'owner key' => 'id'],
    ],
    'a key from a constant of the model' => [
        ['Post' => "class Post extends Model\n{\n    private const string AUTHOR_KEY = 'written_by';\n\n    public function author()\n    {\n        return \$this->belongsTo(User::class, self::AUTHOR_KEY);\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => 'written_by', 'owner key' => 'id'],
        ['foreign key' => 'written_by', 'owner key' => 'id'],
    ],
    'a key Nexus cannot read' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class, strtolower('WRITTEN_BY'));\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => null, 'owner key' => 'id'],
        ['foreign key' => 'written_by', 'owner key' => 'id'],
    ],
    'keys unpacked' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class, ...['written_by', 'uuid']);\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => null, 'owner key' => null],
        ['foreign key' => 'written_by', 'owner key' => 'uuid'],
    ],
    'the key name of the related model' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => "class User extends Model\n{\n    protected \$primaryKey = 'uuid';\n}"],
        'author',
        ['foreign key' => 'author_uuid', 'owner key' => 'uuid'],
        ['foreign key' => 'author_uuid', 'owner key' => 'uuid'],
    ],
    'the key a #[Table] gives the related model' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Table(key: 'uuid')]\nclass User extends Model {}"],
        'author',
        ['foreign key' => 'author_uuid', 'owner key' => 'uuid'],
        ['foreign key' => 'author_uuid', 'owner key' => 'uuid'],
    ],
    'a key name of the related model Nexus cannot read' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => "class User extends Model\n{\n    protected \$primaryKey = PHP_INT_SIZE > 4 ? 'uuid' : 'id';\n}"],
        'author',
        ['foreign key' => null, 'owner key' => null],
        ['foreign key' => 'author_uuid', 'owner key' => 'uuid'],
    ],
    'getKeyName() of the related model' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => "class User extends Model\n{\n    public function getKeyName()\n    {\n        return 'uuid';\n    }\n}"],
        'author',
        ['foreign key' => null, 'owner key' => null],
        ['foreign key' => 'author_uuid', 'owner key' => 'uuid'],
    ],
    'to the model itself' => [
        ['Post' => "class Post extends Model\n{\n    public function parent()\n    {\n        return \$this->belongsTo(self::class);\n    }\n}"],
        'parent',
        ['foreign key' => 'parent_id', 'owner key' => 'id'],
        ['foreign key' => 'parent_id', 'owner key' => 'id'],
    ],
    'guessBelongsToRelation() of the model' => [
        ['Post' => "class Post extends Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n\n    protected function guessBelongsToRelation()\n    {\n        return 'writer';\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => null, 'owner key' => 'id'],
        ['foreign key' => 'writer_id', 'owner key' => 'id'],
    ],
    'in a trait the model uses' => [
        ['Post' => "class Post extends Model\n{\n    use HasAuthor;\n}", 'HasAuthor' => "trait HasAuthor\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => 'class User extends Model {}'],
        'author',
        ['foreign key' => 'author_id', 'owner key' => 'id'],
        ['foreign key' => 'author_id', 'owner key' => 'id'],
    ],
    'by the name a trait adaptation gives it' => [
        ['Post' => "class Post extends Model\n{\n    use HasAuthor {\n        author as writer;\n    }\n}", 'HasAuthor' => "trait HasAuthor\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n}", 'User' => 'class User extends Model {}'],
        'writer',
        ['foreign key' => 'writer_id', 'owner key' => 'id'],
        ['foreign key' => 'writer_id', 'owner key' => 'id'],
    ],
    'hasMany(), by the name of the model' => [
        ['Post' => "class Post extends Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'comments',
        ['foreign key' => 'post_id', 'local key' => 'id'],
        ['foreign key' => 'post_id', 'local key' => 'id'],
    ],
    'hasOne(), keys passed' => [
        ['Post' => "class Post extends Model\n{\n    public function latestComment()\n    {\n        return \$this->hasOne(Comment::class, 'article_id', 'uuid')->latestOfMany();\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'latestComment',
        ['foreign key' => 'article_id', 'local key' => 'uuid'],
        ['foreign key' => 'article_id', 'local key' => 'uuid'],
    ],
    'a foreign key PHP takes for false' => [
        ['Post' => "class Post extends Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class, '');\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'comments',
        ['foreign key' => 'post_id', 'local key' => 'id'],
        ['foreign key' => 'post_id', 'local key' => 'id'],
    ],
    'the key name of the model' => [
        ['Post' => "class Post extends Model\n{\n    protected \$primaryKey = 'uuid';\n\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'comments',
        ['foreign key' => 'post_uuid', 'local key' => 'uuid'],
        ['foreign key' => 'post_uuid', 'local key' => 'uuid'],
    ],
    'getForeignKey() of the model' => [
        ['Post' => "class Post extends Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n\n    public function getForeignKey()\n    {\n        return 'article_id';\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'comments',
        ['foreign key' => null, 'local key' => 'id'],
        ['foreign key' => 'article_id', 'local key' => 'id'],
    ],
    'in a parent, by the name of the model' => [
        ['Record' => "abstract class Record extends Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n}", 'Post' => 'class Post extends Record {}', 'Comment' => 'class Comment extends Model {}'],
        'comments',
        ['foreign key' => 'post_id', 'local key' => 'id'],
        ['foreign key' => 'post_id', 'local key' => 'id'],
    ],
    'a key named with its table' => [
        ['Post' => "class Post extends Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class, 'comments.article_id');\n    }\n}", 'Comment' => 'class Comment extends Model {}'],
        'comments',
        ['foreign key' => null, 'local key' => 'id'],
        ['foreign key' => 'article_id', 'local key' => 'id'],
    ],
]);
