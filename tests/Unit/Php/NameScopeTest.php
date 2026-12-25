<?php

declare(strict_types=1);

use Nexus\Php\NameScope;
use Nexus\Php\PhpFileParser;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * The scope around the class Post of the code.
 */
function nameScopeOf(string $code): NameScope
{
    $statements = new PhpFileParser()->parseCode($code);
    $class = array_find(new NodeFinder()->findInstanceOf($statements, Class_::class), static fn(Class_ $class): bool => $class->name?->toString() === 'Post');

    return NameScope::around($statements, $class ?? throw new LogicException('The code declares no class Post.'));
}

it('resolves a class name as PHP does where the class is declared', function (string $name, string $class): void {
    $scope = nameScopeOf(<<<'PHP'
        <?php

        namespace App\Http\Resources;

        use App\Models;
        use App\Models\Post as Article;
        use Illuminate\Http\Resources\Json\{JsonResource, ResourceCollection as Collection};
        use function App\helper;
        use const App\VERSION;

        class Post extends JsonResource {}
        PHP);

    expect($scope->resolve($name))->toBe($class);
})->with([
    'a fully qualified name' => ['\App\Models\Post', 'App\Models\Post'],
    'an alias' => ['Article', 'App\Models\Post'],
    'an alias written in another case' => ['article', 'App\Models\Post'],
    'an imported namespace' => ['Models\Post', 'App\Models\Post'],
    'a class of a group use' => ['JsonResource', 'Illuminate\Http\Resources\Json\JsonResource'],
    'an alias of a group use' => ['Collection', 'Illuminate\Http\Resources\Json\ResourceCollection'],
    'a name of the namespace' => ['PostResource', 'App\Http\Resources\PostResource'],
    'a function import, which names no class' => ['helper', 'App\Http\Resources\helper'],
]);

it('takes the imports of the namespace that declares the class', function (): void {
    $scope = nameScopeOf(<<<'PHP'
        <?php

        namespace App\Other {
            use App\Models\Comment as Post;
        }

        namespace App\Http\Resources {
            use App\Models\Post as Article;

            class Post {}
        }
        PHP);

    expect($scope->resolve('Article'))->toBe('App\Models\Post')
        ->and($scope->resolve('Post'))->toBe('App\Http\Resources\Post');
});

it('resolves in the global scope of a file without a namespace', function (): void {
    $scope = nameScopeOf("<?php\n\nuse App\\Models\\Post as Article;\n\nclass Post {}\n");

    expect($scope->resolve('Article'))->toBe('App\Models\Post')
        ->and($scope->resolve('Other'))->toBe('Other');
});
