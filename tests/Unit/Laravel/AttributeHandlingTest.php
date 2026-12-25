<?php

declare(strict_types=1);

use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\AttributeAccess;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

/**
 * Why App\Models\Post may read or write its attributes in a way Nexus does not follow, and
 * where, among the models; null when it handles them as Eloquent does.
 *
 * @param array<string, string> $sources as {@see modelFiles()} takes them
 */
function attributeDoubt(array $sources, AttributeAccess $access = AttributeAccess::Read): ?string
{
    $doubt = withModelClasses($sources, static fn(Project $project, ClassIndex $classes): ?Doubt => services()->attributeHandling()->doubt($classes, 'App\Models\Post', $access));

    return $doubt === null ? null : "{$doubt->location}: {$doubt->reason}";
}

it('tells whether a model reads its attributes as Eloquent does', function (array $sources, ?string $doubt): void {
    expect(attributeDoubt($sources))->toBe($doubt);
})->with([
    'a plain model' => [['Post' => 'class Post extends Model {}'], null],
    'traits and a parent of Laravel and its packages' => [
        ['Post' => "class Post extends \\Illuminate\\Foundation\\Auth\\User\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes, \\Laravel\\Sanctum\\HasApiTokens;\n}"],
        null,
    ],
    'a method of the model that reads attributes' => [
        ['Post' => "class Post extends Model\n{\n    public function getAttributeValue(\$key): mixed\n    {\n        return parent::getAttributeValue(\$key);\n    }\n}"],
        'app/Models/Post.php:12: App\Models\Post::getAttributeValue() changes how the model reads its attributes, which Nexus does not follow.',
    ],
    'a method that decides which attributes the model has' => [
        ['Post' => "class Post extends Model\n{\n    public function hasAttribute(\$key): bool\n    {\n        return true;\n    }\n}"],
        'app/Models/Post.php:12: App\Models\Post::hasAttribute() changes how the model reads its attributes, which Nexus does not follow.',
    ],
    'a method of a parent of the project, named in another case' => [
        ['Post' => 'class Post extends Content {}', 'Content' => "abstract class Content extends Model\n{\n    public function __GET(\$key) {}\n}"],
        'app/Models/Content.php:12: App\Models\Content::__get() changes how the model reads its attributes, which Nexus does not follow.',
    ],
    'a method of a trait of the project' => [
        ['Post' => "class Post extends Model\n{\n    use CastsMoney;\n}", 'CastsMoney' => "trait CastsMoney\n{\n    public function getCasts(): array {}\n}"],
        'app/Models/CastsMoney.php:12: App\Models\CastsMoney::getCasts() changes how the model reads its attributes, which Nexus does not follow.',
    ],
    'a trait method an alias names after a method reading goes through' => [
        ['Post' => "class Post extends Model\n{\n    use Translates {\n        Translates::translated as getAttributeValue;\n    }\n}", 'Translates' => "trait Translates\n{\n    public function translated(\$key) {}\n}"],
        'app/Models/Post.php:10: App\Models\Post::getAttributeValue() changes how the model reads its attributes, which Nexus does not follow.',
    ],
    'an abstract method of a trait, which Model implements' => [
        ['Post' => "class Post extends Model\n{\n    use NeedsCasts;\n}", 'NeedsCasts' => "trait NeedsCasts\n{\n    abstract public function getCasts();\n}"],
        null,
    ],
    'a trait outside the project' => [
        ['Post' => "class Post extends Model\n{\n    use \\Spatie\\Translatable\\HasTranslations;\n}"],
        'app/Models/Post.php:10: App\Models\Post uses Spatie\Translatable\HasTranslations, a trait outside the project that Nexus does not read, which may change how the model reads its attributes.',
    ],
    'a parent outside the project' => [
        ['Post' => 'class Post extends Content {}', 'Content' => 'abstract class Content extends \\MongoDB\\Laravel\\Eloquent\\Model {}'],
        'app/Models/Content.php:10: App\Models\Content extends MongoDB\Laravel\Eloquent\Model, a class outside the project that Nexus does not read, which may change how the model reads its attributes.',
    ],
]);

it('tells whether a model writes its attributes as Eloquent does', function (array $sources, ?string $doubt): void {
    expect(attributeDoubt($sources, AttributeAccess::Write))->toBe($doubt);
})->with([
    'a plain model' => [['Post' => 'class Post extends Model {}'], null],
    'a method that only reading goes through' => [
        ['Post' => "class Post extends Model\n{\n    public function getAttributeValue(\$key): mixed\n    {\n        return parent::getAttributeValue(\$key);\n    }\n}"],
        null,
    ],
    'a method of the model that writes attributes' => [
        ['Post' => "class Post extends Model\n{\n    public function setAttribute(\$key, \$value): mixed\n    {\n        return parent::setAttribute(\$key, \$value);\n    }\n}"],
        'app/Models/Post.php:12: App\Models\Post::setAttribute() changes how the model writes its attributes, which Nexus does not follow.',
    ],
    'a save() that moves attributes to another table' => [
        ['Post' => "class Post extends Model\n{\n    public function save(array \$options = []): bool\n    {\n        unset(\$this->attributes['html']);\n\n        return parent::save(\$options);\n    }\n}"],
        'app/Models/Post.php:12: App\Models\Post::save() changes how the model writes its attributes, which Nexus does not follow.',
    ],
    'a method of a trait that picks the columns to insert' => [
        ['Post' => "class Post extends Model\n{\n    use VirtualColumns;\n}", 'VirtualColumns' => "trait VirtualColumns\n{\n    protected function getAttributesForInsert(): array {}\n}"],
        'app/Models/VirtualColumns.php:12: App\Models\VirtualColumns::getAttributesForInsert() changes how the model writes its attributes, which Nexus does not follow.',
    ],
    'a trait outside the project' => [
        ['Post' => "class Post extends Model\n{\n    use \\Stancl\\VirtualColumn\\VirtualColumn;\n}"],
        'app/Models/Post.php:10: App\Models\Post uses Stancl\VirtualColumn\VirtualColumn, a trait outside the project that Nexus does not read, which may change how the model writes its attributes.',
    ],
]);

it('tells whether a model sets its timestamps as Eloquent does', function (array $sources, ?string $doubt): void {
    expect(attributeDoubt($sources, AttributeAccess::Stamp))->toBe($doubt);
})->with([
    'a plain model' => [['Post' => 'class Post extends Model {}'], null],
    'a method that only reading goes through' => [
        ['Post' => "class Post extends Model\n{\n    public function getAttributeValue(\$key): mixed\n    {\n        return parent::getAttributeValue(\$key);\n    }\n}"],
        null,
    ],
    'a method that decides whether the model uses timestamps' => [
        ['Post' => "class Post extends Model\n{\n    public function usesTimestamps(): bool\n    {\n        return false;\n    }\n}"],
        'app/Models/Post.php:12: App\Models\Post::usesTimestamps() changes how the model stamps its attributes, which Nexus does not follow.',
    ],
]);

it('tells whether a model inserts the defaults of its attributes as Eloquent does', function (array $sources, ?string $doubt): void {
    expect(attributeDoubt($sources, AttributeAccess::Insert))->toBe($doubt);
})->with([
    'a plain model' => [['Post' => 'class Post extends Model {}'], null],
    'a method that only setting an attribute goes through' => [
        ['Post' => "class Post extends Model\n{\n    public function setAttribute(\$key, \$value): mixed\n    {\n        return parent::setAttribute(\$key, \$value);\n    }\n}"],
        null,
    ],
    'a save() of the model' => [
        ['Post' => "class Post extends Model\n{\n    public function save(array \$options = []): bool\n    {\n        return parent::save(\$options);\n    }\n}"],
        'app/Models/Post.php:12: App\Models\Post::save() changes how the model inserts its attributes, which Nexus does not follow.',
    ],
    'a method of a trait that picks the columns to insert' => [
        ['Post' => "class Post extends Model\n{\n    use VirtualColumns;\n}", 'VirtualColumns' => "trait VirtualColumns\n{\n    protected function getAttributesForInsert(): array {}\n}"],
        'app/Models/VirtualColumns.php:12: App\Models\VirtualColumns::getAttributesForInsert() changes how the model inserts its attributes, which Nexus does not follow.',
    ],
]);

it('tells whether every query of a model names its columns as Eloquent does', function (array $sources, ?string $doubt): void {
    expect(attributeDoubt($sources, AttributeAccess::Query))->toBe($doubt);
})->with([
    'a plain model' => [['Post' => 'class Post extends Model {}'], null],
    'SoftDeletes of Laravel' => [['Post' => "class Post extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\SoftDeletes;\n}"], null],
    'a method that only reading goes through' => [
        ['Post' => "class Post extends Model\n{\n    public function getAttribute(\$key): mixed\n    {\n        return parent::getAttribute(\$key);\n    }\n}"],
        null,
    ],
    'a query builder of its own' => [
        ['Post' => "class Post extends Model\n{\n    public function newEloquentBuilder(\$query): PostBuilder\n    {\n        return new PostBuilder(\$query);\n    }\n}"],
        'app/Models/Post.php:12: App\Models\Post::newEloquentBuilder() changes how the model queries its attributes, which Nexus does not follow.',
    ],
    'a soft delete column a trait of the project picks' => [
        ['Post' => "class Post extends Model\n{\n    use Archivable;\n}", 'Archivable' => "trait Archivable\n{\n    public function getDeletedAtColumn(): string\n    {\n        return 'archived_at';\n    }\n}"],
        'app/Models/Archivable.php:12: App\Models\Archivable::getDeletedAtColumn() changes how the model queries its attributes, which Nexus does not follow.',
    ],
    'a trait outside the project' => [
        ['Post' => "class Post extends Model\n{\n    use \\Spatie\\Translatable\\HasTranslations;\n}"],
        'app/Models/Post.php:10: App\Models\Post uses Spatie\Translatable\HasTranslations, a trait outside the project that Nexus does not read, which may change how the model queries its attributes.',
    ],
]);
