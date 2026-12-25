<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\ClassIndex;
use Nexus\Php\Handover;

/**
 * Indexes the classes of one case as Nexus reads them, then loads them into PHP under a
 * namespace of their own, so that the cases do not clash, with a model Post unless the case
 * gives one.
 *
 * @param array<string, string> $files the path under the namespace of the case, such as
 *                                     `Http/Resources/PostResource.php` => the code after the
 *                                     namespace line, in which `{case}` stands for the
 *                                     namespace of the case
 *
 * @return array{ClassIndex, class-string<Model>} the classes as Nexus indexed them, and the
 *                                                model
 */
function resourceCase(array $files, string $suite): array
{
    $files = ['Models/Post.php' => 'class Post extends \Illuminate\Database\Eloquent\Model {}', ...$files];
    $namespace = "Nexus\\Tests\\Conformance\\{$suite}\\Case" . md5(serialize($files));
    $code = [];

    foreach ($files as $path => $body) {
        $code["app/{$path}"] = "<?php\n\nnamespace {$namespace}\\" . str_replace('/', '\\', dirname($path)) . ";\n\n" . str_replace('{case}', $namespace, $body) . "\n";
    }

    $root = temporaryProject($code);

    try {
        $classes = services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'));

        foreach (array_keys($code) as $path) {
            require_once "{$root}/{$path}";
        }
    } finally {
        removeDirectory($root);
    }

    $model = "{$namespace}\\Models\\Post";

    if (! is_a($model, Model::class, true)) {
        throw new LogicException("{$model} is not a model.");
    }

    return [$classes, $model];
}

/**
 * @return string how the handover creates its object, then the object, or null without one
 */
function describeHandover(?Handover $handover): ?string
{
    return $handover === null ? null : "{$handover->kind->value} {$handover->object}";
}

it('guesses the resource names Eloquent guesses for a model', function (string $suite): void {
    $post = conformanceModel(['Post' => 'class Post extends Model {}'], $suite);

    expect(services()->apiResources()->guessedNames($post::class))->toBe($post::guessResourceName());
})->with([
    'a model of a Models namespace' => ['Resources\Models'],
    'a model of a sub-namespace' => ['Resources\Models\Admin'],
    'a model outside a Models namespace' => ['Resources\Domain'],
    'a namespace that only starts with Models' => ['Resources\ModelsArchive\Models'],
    'a namespace that holds the name of the model' => ['Resources\Models\Post\Archive'],
]);

it('tells the resource the toResource() of a model creates, as Eloquent picks it', function (array $files): void {
    [$classes, $model] = resourceCase($files, 'ToResource');

    expect(describeHandover(services()->apiResources()->toResource($classes, $model)))->toBe('created ' . new $model()->toResource()::class);
})->with([
    'the name with Resource' => [['Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}']],
    'the name alone' => [['Http/Resources/Post.php' => 'class Post extends \Illuminate\Http\Resources\Json\JsonResource {}']],
    'the name with Resource first' => [[
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/Post.php' => 'class Post extends \Illuminate\Http\Resources\Json\JsonResource {}',
    ]],
    'the resource #[UseResource] names before either' => [[
        'Models/Post.php' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResource(\\{case}\\Http\\Resources\\PostSummary::class)]\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}",
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/PostSummary.php' => 'class PostSummary extends \Illuminate\Http\Resources\Json\JsonResource {}',
    ]],
]);

it('tells what the toResourceCollection() of a collection of models creates, as Eloquent picks it', function (array $files): void {
    [$classes, $model] = resourceCase($files, 'ToResourceCollection');
    $created = new Collection([new $model()])->toResourceCollection();
    $expected = $created instanceof AnonymousResourceCollection ? "collected {$created->collects}" : 'created ' . $created::class;

    expect(describeHandover(services()->apiResources()->toResourceCollection($classes, $model)))->toBe($expected);
})->with([
    'each model wrapped in the resource of its name' => [['Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}']],
    'each model wrapped in the resource of the name alone' => [['Http/Resources/Post.php' => 'class Post extends \Illuminate\Http\Resources\Json\JsonResource {}']],
    'the collection of the name' => [[
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/PostCollection.php' => 'class PostCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
    ]],
    'the collection of the name with Resource first' => [[
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/PostResourceCollection.php' => 'class PostResourceCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
        'Http/Resources/PostCollection.php' => 'class PostCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
    ]],
    'the resource #[UseResource] names, before a collection of the name' => [[
        'Models/Post.php' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResource(\\{case}\\Http\\Resources\\PostSummary::class)]\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}",
        'Http/Resources/PostSummary.php' => 'class PostSummary extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/PostCollection.php' => 'class PostCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
    ]],
    'the collection #[UseResourceCollection] names, before all' => [[
        'Models/Post.php' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResourceCollection(\\{case}\\Http\\Resources\\Archive::class)]\n#[\\Illuminate\\Database\\Eloquent\\Attributes\\UseResource(\\{case}\\Http\\Resources\\PostSummary::class)]\nclass Post extends \\Illuminate\\Database\\Eloquent\\Model {}",
        'Http/Resources/PostSummary.php' => 'class PostSummary extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/Archive.php' => 'class Archive extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
    ]],
]);
