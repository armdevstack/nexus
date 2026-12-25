<?php

declare(strict_types=1);

use Nexus\Graph\NodeSearch;
use Nexus\Impact\ChangesUnavailable;
use Nexus\Impact\CodeChange;
use Nexus\Impact\NamedChanges;
use Nexus\Impact\NodeChange;

/**
 * The changes the names place in the blog fixture, each as what changes and the line it
 * starts from.
 *
 * @param list<string> $names
 *
 * @return list<string>
 */
function namedChangesInBlog(array $names): array
{
    $analysis = services()->analyzer()->analyze(services()->projectLoader()->load(fixturePath('blog')));
    $changes = new NamedChanges(new NodeSearch())->of($analysis, $names);

    return [
        ...array_map(static fn(CodeChange $change): string => "{$change->id()} at {$change->location}", $changes->code),
        ...array_map(static fn(NodeChange $change): string => "{$change->node} at {$change->location}", $changes->nodes),
    ];
}

it('places a named change in the method, the class or the node it names', function (string $name, string $change): void {
    expect(namedChangesInBlog([$name]))->toBe([$change]);
})->with([
    'a method' => ['App\Http\Controllers\PostController::show', 'code:App\Http\Controllers\PostController::show at app/Http/Controllers/PostController.php:31'],
    'a method in another case, with a leading backslash' => ['\app\models\post::CATEGORY', 'code:App\Models\Post::category at app/Models/Post.php:14'],
    'a class' => ['App\Models\Post', 'code:App\Models\Post at app/Models/Post.php:8'],
    'an abstract parent' => ['App\Models\BaseModel', 'code:App\Models\BaseModel at app/Models/BaseModel.php:7'],
    'a model by its id' => ['model:App\Models\Comment', 'code:App\Models\Comment at app/Models/Comment.php:5'],
    'a job by its id' => ['job:App\Jobs\RefreshTagCounts', 'code:App\Jobs\RefreshTagCounts at app/Jobs/RefreshTagCounts.php:9'],
    'an action as the graph names it' => ['App\Http\Controllers\PostController@index', 'code:App\Http\Controllers\PostController::index at app/Http/Controllers/PostController.php:17'],
    'a listener by its id' => ['listener:App\Listeners\RecordPublication@handle', 'code:App\Listeners\RecordPublication::handle at app/Listeners/RecordPublication.php:10'],
    'a table by its name' => ['comments', 'table:comments at database/migrations/2024_02_02_000000_create_comments_table.php:12'],
    'a table by its id' => ['table:posts', 'table:posts at database/migrations/2024_01_10_000000_create_posts_table.php:11'],
    'a column, which stands for its table' => ['posts.title', 'table:posts at database/migrations/2024_01_10_000000_create_posts_table.php:14'],
    'a dropped column, which stands for its table' => ['dropped_column:posts.body', 'table:posts at database/migrations/2024_02_01_000000_change_posts_table.php:14'],
    'a migration' => ['migration:2024_02_02_000000_create_comments_table', 'migration:2024_02_02_000000_create_comments_table at database/migrations/2024_02_02_000000_create_comments_table.php:1'],
]);

it('places each change once, the code first, sorted', function (): void {
    expect(namedChangesInBlog(['table:posts', 'App\Models\Post', 'posts.title', 'app\models\post', 'App\Models\Comment']))->toBe([
        'code:App\Models\Comment at app/Models/Comment.php:5',
        'code:App\Models\Post at app/Models/Post.php:8',
        'table:posts at database/migrations/2024_01_10_000000_create_posts_table.php:14',
    ]);
});

it('says why a name places no change, and what to name instead', function (string $name, string $reason): void {
    expect(static fn(): array => namedChangesInBlog([$name]))->toThrow(ChangesUnavailable::class, $reason);
})->with([
    'nothing Nexus read' => ['App\Models\Invoice', 'Nexus read no class, method or node App\Models\Invoice in the project. Name a method as Class::method, a class by its full name, or a node of the graph, which `graph --find` lists.'],
    'a method of no class' => ['App\Models\Invoice::pay', 'Nexus read no class, trait, interface or enum App\Models\Invoice in the project.'],
    'a method the class inherits' => ['App\Models\Post::save', 'App\Models\Post declares no method save() itself. Name the class or the trait that declares it.'],
    'a route, which no line declares' => ['route:GET /posts', 'No line of the source declares route:GET /posts, so a change cannot start from it. Name the code behind it, such as the action of a route.'],
]);
