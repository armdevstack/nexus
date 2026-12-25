<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * an attribute of App\Models\Post and the mutator Nexus finds for it, or why Nexus cannot tell.
 * The unit test of Laravel\Mutators checks the answers; tests/Conformance loads every model
 * into Eloquent and checks that Eloquent finds a mutator exactly where Nexus does.
 */
dataset('mutators', [
    'a set...Attribute() method' => [
        ['Post' => "class Post extends Model\n{\n    public function setSummaryAttribute(\$value): void\n    {\n        \$this->attributes['abstract'] = \$value;\n    }\n}"],
        'summary',
        'App\Models\Post::setSummaryAttribute() at app/Models/Post.php:12',
    ],
    'a set...Attribute() method of a snake case column' => [
        ['Post' => "class Post extends Model\n{\n    protected function setPublishedAtAttribute(\$value): void {}\n}"],
        'published_at',
        'App\Models\Post::setPublishedAtAttribute() at app/Models/Post.php:12',
    ],
    'an Attribute made with a setter' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(\n            get: fn (\$value) => \$value,\n            set: fn (\$value) => ['abstract' => \$value],\n        );\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12',
    ],
    'an Attribute made with a setter passed second' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(null, fn (\$value) => ['abstract' => \$value])->shouldCache();\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12',
    ],
    'an Attribute made by set()' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::set(fn (\$value) => ['abstract' => \$value]);\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12',
    ],
    'an Attribute made with new and a setter' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): ?Attribute\n    {\n        return new Attribute(set: fn (\$value) => ['abstract' => \$value]);\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12',
    ],
    'an Attribute made with a getter only' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::make(get: fn (\$value) => \$value);\n    }\n}"],
        'summary',
        null,
    ],
    'an Attribute made by get()' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn (\$value) => \$value);\n    }\n}"],
        'summary',
        null,
    ],
    'an Attribute made with a null setter' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        return new Attribute(fn (\$value) => \$value, null);\n    }\n}"],
        'summary',
        null,
    ],
    'a method named after the attribute that returns a relation' => [
        ['Post' => "class Post extends Model\n{\n    public function author(): BelongsTo\n    {\n        return \$this->belongsTo(Post::class);\n    }\n}"],
        'author',
        null,
    ],
    'a set...Attribute() method of a trait' => [
        ['Post' => "class Post extends Model\n{\n    use HasSummary;\n}", 'HasSummary' => "trait HasSummary\n{\n    public function setSummaryAttribute(\$value): void {}\n}"],
        'summary',
        'App\Models\HasSummary::setSummaryAttribute() at app/Models/HasSummary.php:12',
    ],
    'an Attribute with a setter in a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::set(fn (\$value) => ['abstract' => \$value]);\n    }\n}"],
        'summary',
        'App\Models\Content::summary() at app/Models/Content.php:12',
    ],
    'a set...Attribute() method before an Attribute without a setter' => [
        ['Post' => "class Post extends Model\n{\n    public function setSummaryAttribute(\$value): void {}\n\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn (\$value) => \$value);\n    }\n}"],
        'summary',
        'App\Models\Post::setSummaryAttribute() at app/Models/Post.php:12',
    ],
    'a JSON path, which no mutator takes' => [
        ['Post' => "class Post extends Model\n{\n    public function setOptionsAttribute(\$value): void {}\n}"],
        'options->theme',
        null,
    ],
    'an Attribute made in one of two returns' => [
        ['Post' => "class Post extends Model\n{\n    protected function summary(): Attribute\n    {\n        if (true) {\n            return Attribute::get(fn (\$value) => \$value);\n        }\n\n        return Attribute::set(fn (\$value) => ['abstract' => \$value]);\n    }\n}"],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:12: Nexus cannot read whether App\Models\Post::summary() sets the attribute: it reads the Attribute made in the only return statement of the method, at its end.',
    ],
    'a method a trait adaptation picks' => [
        [
            'Post' => "class Post extends Model\n{\n    use HasSummary, HasAbstract {\n        HasAbstract::summary insteadof HasSummary;\n    }\n}",
            'HasSummary' => "trait HasSummary\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::get(fn (\$value) => \$value);\n    }\n}",
            'HasAbstract' => "trait HasAbstract\n{\n    protected function summary(): Attribute\n    {\n        return Attribute::set(fn (\$value) => ['abstract' => \$value]);\n    }\n}",
        ],
        'summary',
        'App\Models\Post::summary() at app/Models/Post.php:10: Nexus cannot tell which method PHP runs for the mutator summary(): the trait adaptations of App\Models\Post decide it.',
    ],
]);
