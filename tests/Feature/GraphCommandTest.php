<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs the graph command on the blog fixture, which it does not write to.
 *
 * @param array<string, mixed> $input the options of the run
 */
function runGraph(array $input, ?string $path = null): CommandTester
{
    $tester = new CommandTester(new Application()->find('graph'));
    $tester->execute(['path' => $path ?? fixturePath('blog'), ...$input], ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

it('lists the nodes a text finds, of one kind when asked, with where the source declares them', function (): void {
    $tester = runGraph(['--find' => 'POST', '--kind' => 'model', '--static' => true]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getErrorOutput())->toBe('')
        ->and(flatten($tester->getDisplay()))
        ->toContain('Kind Node Location')
        ->toContain('model App\Models\Post app/Models/Post.php:8 model App\Models\PostTag app/Models/PostTag.php:7')
        ->toContain('[OK] 2 nodes. Show one with --node=<kind>:<node>.');
});

it('lists every node of a kind, the routes the project registers among them', function (): void {
    $tester = runGraph(['--kind' => 'route']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))
        ->toContain('route GET /posts/{post}')
        ->toContain('route POST /posts')
        ->toContain('[OK] 8 nodes.');
});

it('says that no node matches', function (): void {
    $tester = runGraph(['--find' => 'invoices', '--static' => true]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain('[WARNING] No node of the graph matches.');
});

it('shows a node a name stands for, its attributes and its edges in both directions', function (): void {
    $tester = runGraph(['--node' => 'App\Models\Post', '--kind' => 'model', '--static' => true]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))
        ->toContain('Node model:App\Models\Post Location app/Models/Post.php:8 table posts pivot no')
        ->toContain('From it ------- --------- ------------- ------------ ----------------------- Edge Node Confidence Evidence')
        ->toContain('maps_to table:posts inferred app/Models/Post.php:8')
        ->toContain('To it')
        ->toContain('wraps resource:App\Http\Resources\PostResource inferred app/Http/Resources/PostResource.php:8')
        ->toContain('[OK] model:App\Models\Post has 1 edge from it and 2 to it.');
});

it('shows a route by its id, with the action it routes to', function (): void {
    $tester = runGraph(['--node' => 'route:GET /posts/{post}']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))
        ->toContain('Location unknown name posts.show methods GET middleware web')
        ->toContain('routes_to action:App\Http\Controllers\PostController@show certain')
        ->toContain('has 1 edge from it and 0 to it.');
});

it('prints a node and its edges as JSON', function (): void {
    $tester = runGraph(['--node' => 'posts.user_id', '--format' => 'json', '--static' => true]);
    $report = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($report['warnings'])->toBe([])
        ->and($report['node'])->toMatchArray(['id' => 'column:posts.user_id', 'kind' => 'column', 'label' => 'posts.user_id', 'location' => 'database/migrations/2024_01_10_000000_create_posts_table.php:13'])
        ->and($report['node']['attributes'])->toMatchArray(['name' => 'user_id', 'type' => 'foreignId', 'nullable' => false])
        ->and($report['edges_from'])->toBe([[
            'source' => 'column:posts.user_id',
            'target' => 'column:users.id',
            'kind' => 'references',
            'confidence' => 'inferred',
            'evidence' => 'database/migrations/2024_01_10_000000_create_posts_table.php:13',
        ]])
        ->and(array_column($report['edges_to'], 'kind', 'source'))->toBe(['table:posts' => 'has_column']);
});

it('prints the nodes found as JSON', function (): void {
    $tester = runGraph(['--kind' => 'table', '--find' => 'post', '--format' => 'json', '--static' => true]);
    $report = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(array_keys($report))->toBe(['warnings', 'nodes'])
        ->and(array_column($report['nodes'], 'id'))->toContain('table:posts')
        ->and(array_unique(array_column($report['nodes'], 'kind')))->toBe(['table']);
});

it('fails on a name of no node, of any kind or of the kind asked for', function (array $input, string $error): void {
    $tester = runGraph([...$input, '--static' => true]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(flatten($tester->getErrorOutput()))->toContain($error);
})->with([
    'no node' => [['--node' => 'invoices'], '[ERROR] The graph has no node invoices. Search for one with --find.'],
    'a name with console markup, shown as it is' => [['--node' => '<error>posts</error>'], '[ERROR] The graph has no node <error>posts</error>. Search for one with --find.'],
    'a node of another kind' => [['--node' => 'posts', '--kind' => 'model'], '[ERROR] The graph has no node posts. Search for one with --find.'],
]);

it('fails on a name several nodes share, naming them, and shows the one its id names', function (): void {
    $root = temporaryProject(modelFiles([
        'Import' => "class Import extends Model implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle(): void {}\n}",
    ]));

    try {
        $shared = runGraph(['--node' => 'App\Models\Import', '--static' => true], $root);
        $one = runGraph(['--node' => 'job:App\Models\Import', '--static' => true], $root);
    } finally {
        removeDirectory($root);
    }

    expect($shared->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($shared->getErrorOutput()))->toContain('[ERROR] App\Models\Import names 2 nodes: job:App\Models\Import, model:App\Models\Import. Name one by its id.')
        ->and($one->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($one->getDisplay()))->toContain('Node job:App\Models\Import');
});

it('refuses options that ask nothing or cannot be used, without reading the project', function (array $input, string $error): void {
    $tester = runGraph($input, '/no/such/project');

    expect($tester->getStatusCode())->toBe(Command::INVALID)
        ->and(flatten($tester->getErrorOutput()))->toContain($error);
})->with([
    'no question' => [[], '[ERROR] Ask the graph something: --find=<text> or --kind=<kind> lists nodes, --node=<node> shows one.'],
    'a node and a search' => [['--node' => 'posts', '--find' => 'post'], '[ERROR] Give --node to show a node or --find to search, not both.'],
    'an unknown kind' => [['--kind' => 'view'], '[ERROR] The --kind option must be one of route, action, job, listener, model, resource, table, column, dropped_column, migration.'],
    'an unknown format' => [['--find' => 'post', '--format' => 'xml'], '[ERROR] The --format option must be "text" or "json".'],
]);

it('fails on a directory that is no Laravel project', function (): void {
    $tester = runGraph(['--find' => 'post'], sys_get_temp_dir());

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getErrorOutput())->not->toBe('');
});
