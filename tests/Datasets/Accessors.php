<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * an attribute of App\Models\Post and the accessor Nexus finds for it: the method, where it
 * receives the value and what it declares for it, or why Nexus cannot tell. The unit test of
 * Laravel\Accessors checks the answers; tests/Conformance loads every model into Eloquent and
 * checks that Eloquent calls the same accessor and throws a TypeError on null where Nexus says.
 */
dataset('accessors', [
    'a get...Attribute() method' => [
        ['Post' => "class Post extends Model\n{\n    public function getSummaryAttribute(string \$value): string\n    {\n        return \$value;\n    }\n}"],
        'summary',
        'App\Models\Post::getSummaryAttribute() at app/Models/Post.php:12: string, rejects null',
    ],
    'a get...Attribute() method of a snake case column' => [
        ['Post' => "class Post extends Model\n{\n    public function getPublishedAtAttribute(?string \$value) {}\n}"],
        'published_at',
        'App\Models\Post::getPublishedAtAttribute() at app/Models/Post.php:12: ?string, takes null',
    ],
    'a get...Attribute() method that takes no value' => [
        ['Post' => "class Post extends Model\n{\n    public function getSummaryAttribute(): string\n    {\n        return 'none';\n    }\n}"],
        'summary',
        'App\Models\Post::getSummaryAttribute() at app/Models/Post.php:12: untyped, takes null',
    ],
    'an Attribute made with a getter' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(\n            get: fn (string \$value) => ucfirst(\$value),\n        );\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:15: string, rejects null',
    ],
    'an Attribute made with a getter passed first' => [
        ['Post' => "class Post extends Model\n{\n    protected function publishedAt(): Attribute\n    {\n        return Attribute::make(static fn (string \$value): Carbon => Carbon::parse(\$value));\n    }\n}"],
        'published_at',
        'App\Models\Post::publishedAt() at app/Models/Post.php:14: string, rejects null',
    ],
    'an Attribute made with new and a closure' => [
        ['Post' => "class Post extends Model\n{\n    protected function views(): Attribute\n    {\n        return new Attribute(get: function (int \$value): int {\n            return \$value;\n        });\n    }\n}"],
        'views',
        'App\Models\Post::views() at app/Models/Post.php:14: int, rejects null',
    ],
    'Attribute::get(), cached' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        \$trim = true;\n\n        return Attribute::get(fn (?string \$value) => \$value)->shouldCache();\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:16: ?string, takes null',
    ],
    'Attribute::get(), without object caching' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn (string \$value) => \$value)->withoutObjectCaching();\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:14: string, rejects null',
    ],
    'an Attribute passed through a method that may give something else' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn (string \$value) => \$value)->through(\$this->formatter);\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12: Nexus cannot read what the accessor App\Models\Post::summary() takes: it reads a getter that is a closure passed to Attribute::make(), Attribute::get() or new Attribute() in the only return statement of the method, at its end.',
    ],
    'a getter that also takes the attributes' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(get: fn (mixed \$value, array \$attributes) => \$value);\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:14: mixed, takes null',
    ],
    'an Attribute with a setter only' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(set: fn (string \$value) => trim(\$value));\n    }\n}"],
        'summary',
        null,
    ],
    'Attribute::set()' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::set(fn (string \$value) => trim(\$value));\n    }\n}"],
        'summary',
        null,
    ],
    'a method named after the column that returns a relation' => [
        ['Post' => "class Post extends Model\n{\n    public function author(): BelongsTo\n    {\n        return \$this->belongsTo(User::class);\n    }\n}"],
        'author',
        null,
    ],
    'a method that declares no return type, which Eloquent does not take for an accessor' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary()\n    {\n        return Attribute::make(get: fn (string \$value) => \$value);\n    }\n}"],
        'summary',
        null,
    ],
    'a getter that is not a closure' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(get: \$this->format(...));\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12: Nexus cannot read what the accessor App\Models\Post::summary() takes: it reads a getter that is a closure passed to Attribute::make(), Attribute::get() or new Attribute() in the only return statement of the method, at its end.',
    ],
    'an Attribute the method does not return at its end' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        if (\$this->draft) {\n            return Attribute::make(get: fn () => null);\n        }\n\n        return \$this->summaryAttribute;\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12: Nexus cannot read what the accessor App\Models\Post::summary() takes: it reads a getter that is a closure passed to Attribute::make(), Attribute::get() or new Attribute() in the only return statement of the method, at its end.',
    ],
    'an Attribute returned early, before the one that ends the method' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        if (\$this->exists) {\n            return Attribute::make(get: fn (?string \$value) => \$value);\n        }\n\n        return Attribute::make(get: fn (string \$value) => \$value);\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12: Nexus cannot read what the accessor App\Models\Post::summary() takes: it reads a getter that is a closure passed to Attribute::make(), Attribute::get() or new Attribute() in the only return statement of the method, at its end.',
    ],
    'an Attribute declared as Attribute|null, which PHP reflects as ?Attribute' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute|null\n    {\n        return Attribute::make(get: fn (string \$value) => \$value);\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:14: string, rejects null',
    ],
    'a get...Attribute() method over an Attribute one, as Eloquent calls it first' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(get: fn (?string \$value) => \$value);\n    }\n\n    public function getSummaryAttribute(int \$value) {}\n}"],
        'summary',
        'App\Models\Post::getSummaryAttribute() at app/Models/Post.php:17: int, rejects null',
    ],
    'an accessor a trait adaptation picks' => [
        [
            'Post' => "class Post extends Model\n{\n    use HasTitle, FormatsTitle {\n        FormatsTitle::title insteadof HasTitle;\n    }\n}",
            'HasTitle' => "trait HasTitle\n{\n    protected function title(): Attribute\n    {\n        return Attribute::make(get: fn (string \$value) => \$value);\n    }\n}",
            'FormatsTitle' => "trait FormatsTitle\n{\n    protected function title(): Attribute\n    {\n        return Attribute::make(get: fn (?string \$value) => \$value);\n    }\n}",
        ],
        'title',
        'App\Models\Post::title() at app/Models/Post.php:10: Nexus cannot tell which method PHP runs for the accessor title(): the trait adaptations of App\Models\Post decide it.',
    ],
    'an abstract accessor of a trait, which the parent implements' => [
        [
            'Post' => "class Post extends Content\n{\n    use NeedsTitle;\n}",
            'NeedsTitle' => "trait NeedsTitle\n{\n    abstract protected function title(): Attribute;\n}",
            'Content' => "abstract class Content extends Model\n{\n    protected function title(): Attribute\n    {\n        return Attribute::make(get: fn (string \$value) => \$value);\n    }\n}",
        ],
        'title',
        'App\Models\Content::title() at app/Models/Content.php:14: string, rejects null',
    ],
    'no accessor' => [
        ['Post' => "class Post extends Model\n{\n    protected \$table = 'posts';\n}"],
        'summary',
        null,
    ],
    'an accessor of a parent of the model' => [
        [
            'Post' => "class Post extends Content\n{\n    use HasSummary;\n}",
            'Content' => "abstract class Content extends Model\n{\n    protected function title(): Attribute\n    {\n        return Attribute::make(get: fn (string \$value) => \$value);\n    }\n}",
            'HasSummary' => "trait HasSummary\n{\n    public function getSummaryAttribute(string \$value) {}\n}",
        ],
        'title',
        'App\Models\Content::title() at app/Models/Content.php:14: string, rejects null',
    ],
    'an accessor of a trait the model uses' => [
        [
            'Post' => "class Post extends Content\n{\n    use HasSummary;\n}",
            'Content' => "abstract class Content extends Model\n{\n    protected function title(): Attribute\n    {\n        return Attribute::make(get: fn (string \$value) => \$value);\n    }\n}",
            'HasSummary' => "trait HasSummary\n{\n    public function getSummaryAttribute(string \$value) {}\n}",
        ],
        'summary',
        'App\Models\HasSummary::getSummaryAttribute() at app/Models/HasSummary.php:12: string, rejects null',
    ],
]);
