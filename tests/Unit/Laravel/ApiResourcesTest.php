<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\ClassIndex;
use Nexus\Php\Handover;

/**
 * Indexes a project of the given files, each written without its opening tag.
 *
 * @param array<string, string> $files path => code
 */
function resourceClasses(array $files): ClassIndex
{
    $root = temporaryProject(array_map(static fn(string $code): string => "<?php\n\n{$code}\n", $files));

    try {
        return services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'));
    } finally {
        removeDirectory($root);
    }
}

it('tells which classes are API resources', function (string $code, bool $expected): void {
    $classes = resourceClasses([
        'app/Http/Resources/BaseResource.php' => "namespace App\\Http\\Resources;\n\nabstract class BaseResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        'app/Http/Resources/Subject.php' => "namespace App\\Http\\Resources;\n\n{$code}",
    ]);
    $subject = $classes->find('App\Http\Resources\Subject');

    expect($subject !== null && services()->apiResources()->isResource($classes, $subject))->toBe($expected);
})->with([
    'a JsonResource' => ['class Subject extends \Illuminate\Http\Resources\Json\JsonResource {}', true],
    'a resource through a base resource of the project' => ['class Subject extends BaseResource {}', true],
    'an abstract resource' => ['abstract class Subject extends \Illuminate\Http\Resources\Json\JsonResource {}', false],
    'a JSON:API resource' => ['class Subject extends \Illuminate\Http\Resources\JsonApi\JsonApiResource {}', true],
    'a collection of resources' => ['class Subject extends \Illuminate\Http\Resources\Json\ResourceCollection {}', false],
    'an anonymous collection of resources' => ['class Subject extends \Illuminate\Http\Resources\Json\AnonymousResourceCollection {}', false],
    'any other class' => ['class Subject {}', false],
]);

it('picks the resource toResource() gives a model', function (array $files, ?string $expected): void {
    $model = array_key_first($files) === null ? '' : 'App\\' . str_replace('/', '\\', substr(array_key_first($files), 4, -4));
    $classes = resourceClasses([
        'app/Http/Resources/PostResource.php' => "namespace App\\Http\\Resources;\n\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        'app/Http/Resources/Admin/Post.php' => "namespace App\\Http\\Resources\\Admin;\n\nclass Post extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        'app/Http/Resources/Archive.php' => "namespace App\\Http\\Resources;\n\nclass Archive {}",
        ...$files,
    ]);
    $resource = services()->apiResources()->forModel($classes, $model);

    expect($resource === null ? null : ($resource->declared ? 'declared ' : 'named ') . "{$resource->resource} at {$resource->location}")->toBe($expected);
})->with([
    'the name Laravel gives it' => [
        ['app/Models/Post.php' => "namespace App\\Models;\n\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}"],
        'named App\Http\Resources\PostResource at app/Http/Resources/PostResource.php:5',
    ],
    'the plain name in a sub-namespace' => [
        ['app/Models/Admin/Post.php' => "namespace App\\Models\\Admin;\n\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}"],
        'named App\Http\Resources\Admin\Post at app/Http/Resources/Admin/Post.php:5',
    ],
    'the #[UseResource] attribute' => [
        ['app/Models/Post.php' => "namespace App\\Models;\n\n#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResource(\\App\\Http\\Resources\\Admin\\Post::class)]\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}"],
        'declared App\Http\Resources\Admin\Post at app/Models/Post.php:5',
    ],
    'an attribute naming a class outside the project' => [
        ['app/Models/Post.php' => "namespace App\\Models;\n\n#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResource(\\Vendor\\PostResource::class)]\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}"],
        null,
    ],
    'an attribute naming a class that is not a resource' => [
        ['app/Models/Post.php' => "namespace App\\Models;\n\n#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResource(\\App\\Http\\Resources\\Archive::class)]\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}"],
        null,
    ],
    'a model with no resource of its name' => [
        ['app/Models/Comment.php' => "namespace App\\Models;\n\nclass Comment extends \\Illuminate\\Database\\Eloquent\\Model {}"],
        null,
    ],
    'a model outside a Models namespace' => [
        ['app/Domain/Post.php' => "namespace App\\Domain;\n\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}"],
        null,
    ],
]);

it('finds no resource for toResource() or toResourceCollection() where Laravel runs other code, or one outside the project', function (string $model, ?string $resource, ?string $collection): void {
    $classes = resourceClasses([
        'app/Http/Resources/PostResource.php' => "namespace App\\Http\\Resources;\n\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        'app/Http/Resources/PostCollection.php' => "namespace App\\Http\\Resources;\n\nclass PostCollection extends \\Illuminate\\Http\\Resources\\Json\\JsonResource {}",
        'app/Models/Post.php' => "namespace App\\Models;\n\n{$model}",
    ]);
    $describe = static fn(?Handover $handover): ?string => $handover === null ? null : "{$handover->kind->value} {$handover->object}";

    expect($describe(services()->apiResources()->toResource($classes, 'App\Models\Post')))->toBe($resource)
        ->and($describe(services()->apiResources()->toResourceCollection($classes, 'App\Models\Post')))->toBe($collection);
})->with([
    'a class named as the collection that is no collection of resources' => [
        'class Post extends \Illuminate\Database\Eloquent\Model {}',
        'created App\Http\Resources\PostResource',
        'collected App\Http\Resources\PostResource',
    ],
    'a model that declares toResource() itself, whose code the call graph follows' => [
        "class Post extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function toResource(\$resourceClass = null) {}\n}",
        null,
        'collected App\Http\Resources\PostResource',
    ],
    'attributes that name classes outside the project' => [
        "#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResource(\\Vendor\\PostResource::class)]\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}",
        null,
        null,
    ],
    'a #[UseResourceCollection] that names no collection of resources' => [
        "#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResourceCollection(\\App\\Http\\Resources\\PostResource::class)]\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}",
        'created App\Http\Resources\PostResource',
        null,
    ],
]);
