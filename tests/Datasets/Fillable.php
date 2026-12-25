<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, with
 * the fillable attributes Nexus reads for App\Models\Post, each with the class that lists it and
 * the line, or why Nexus cannot tell. The unit test of Laravel\Fillable checks the answers;
 * tests/Conformance loads every model Nexus reads into Eloquent and requires getFillable() to
 * give the same attributes.
 */
dataset('fillable', [
    'a $fillable property' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = [\n        'title',\n        'summary',\n    ];\n}"],
        ['title by App\Models\Post at app/Models/Post.php:13', 'summary by App\Models\Post at app/Models/Post.php:14'],
    ],
    'the #[Fillable] attribute, given strings' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable('title', 'summary')]\nclass Post extends Model {}"],
        ['title by App\Models\Post at app/Models/Post.php:10', 'summary by App\Models\Post at app/Models/Post.php:10'],
    ],
    'the #[Fillable] attribute, given an array' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable([\n    'title',\n    'summary',\n])]\nclass Post extends Model {}"],
        ['title by App\Models\Post at app/Models/Post.php:11', 'summary by App\Models\Post at app/Models/Post.php:12'],
    ],
    'the #[Fillable] attribute added to $fillable' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable('summary', 'title')]\nclass Post extends Model\n{\n    protected \$fillable = ['title'];\n}"],
        ['title by App\Models\Post at app/Models/Post.php:13', 'summary by App\Models\Post at app/Models/Post.php:10'],
    ],
    'the #[Fillable] attribute of a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable('title')]\nabstract class Content extends Model {}"],
        ['title by App\Models\Content at app/Models/Content.php:10'],
    ],
    'the nearest #[Fillable] attribute alone' => [
        [
            'Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable('summary')]\nclass Post extends Content {}",
            'Content' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable('title')]\nabstract class Content extends Model {}",
        ],
        ['summary by App\Models\Post at app/Models/Post.php:10'],
    ],
    'the #[Fillable] attribute of a trait' => [
        ['Post' => "class Post extends Model\n{\n    use HasSummary;\n}", 'HasSummary' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable('summary')]\ntrait HasSummary {}"],
        ['summary by App\Models\HasSummary at app/Models/HasSummary.php:10'],
    ],
    'no $fillable property' => [
        ['Post' => 'class Post extends Model {}'],
        [],
    ],
    'a JSON path' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['title', 'options->theme'];\n}"],
        ['title by App\Models\Post at app/Models/Post.php:12', 'options->theme by App\Models\Post at app/Models/Post.php:12'],
    ],
    'the $fillable of a parent' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    protected \$fillable = ['title'];\n}"],
        ['title by App\Models\Content at app/Models/Content.php:12'],
    ],
    'a $fillable that replaces the one of a parent' => [
        ['Post' => "class Post extends Content\n{\n    protected \$fillable = ['summary'];\n}", 'Content' => "abstract class Content extends Model\n{\n    protected \$fillable = ['title'];\n}"],
        ['summary by App\Models\Post at app/Models/Post.php:12'],
    ],
    'a $fillable from a constant' => [
        ['Post' => "class Post extends Model\n{\n    private const array FIELDS = ['title', 'summary'];\n\n    protected \$fillable = self::FIELDS;\n}"],
        ['title by App\Models\Post at app/Models/Post.php:14', 'summary by App\Models\Post at app/Models/Post.php:14'],
    ],
    'a constant spread into $fillable' => [
        ['Post' => "class Post extends Model\n{\n    private const array FIELDS = ['title'];\n\n    protected \$fillable = [\n        ...self::FIELDS,\n        'summary',\n    ];\n}"],
        ['title by App\Models\Post at app/Models/Post.php:15', 'summary by App\Models\Post at app/Models/Post.php:16'],
    ],
    'mergeFillable() in the initializer of a trait' => [
        [
            'Post' => "class Post extends Model\n{\n    use HasSummary;\n\n    protected \$fillable = ['title'];\n}",
            'HasSummary' => "trait HasSummary\n{\n    public function initializeHasSummary(): void\n    {\n        \$this->mergeFillable(['summary', 'title']);\n    }\n}",
        ],
        ['title by App\Models\Post at app/Models/Post.php:14', 'summary by App\Models\HasSummary at app/Models/HasSummary.php:14'],
    ],
    'an entry Nexus cannot read' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['title', \\Domain\\Fields::SUMMARY];\n}"],
        'doubt at app/Models/Post.php:12: Cannot read the $fillable of App\Models\Post: Nexus reads an array of strings.',
    ],
    'a fillable() call' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['title'];\n\n    public function useShortForm(): static\n    {\n        return \$this->fillable(['title']);\n    }\n}"],
        'doubt at app/Models/Post.php:16: App\Models\Post::useShortForm() replaces the fillable attributes of a model, which Nexus does not follow.',
    ],
    'a write to the property' => [
        ['Post' => "class Post extends Model\n{\n    protected \$fillable = ['title'];\n\n    public function allowSummary(): void\n    {\n        \$this->fillable[] = 'summary';\n    }\n}"],
        'doubt at app/Models/Post.php:16: App\Models\Post::allowSummary() writes the fillable property of a model, which Nexus does not follow.',
    ],
    'mergeFillable() of a variable' => [
        ['Post' => "class Post extends Model\n{\n    public function allow(array \$fields): void\n    {\n        \$this->mergeFillable(\$fields);\n    }\n}"],
        'doubt at app/Models/Post.php:14: Cannot read the attributes App\Models\Post::allow() merges into the fillable ones: Nexus reads an array of strings.',
    ],
    'a #[Fillable] attribute Nexus cannot read' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Fillable(\\Domain\\Columns::TITLE)]\nclass Post extends Model {}"],
        'doubt at app/Models/Post.php:10: Cannot read the #[Fillable] attribute of App\Models\Post: Nexus reads strings, or an array of strings.',
    ],
]);
