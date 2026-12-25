<?php

declare(strict_types=1);

use Nexus\Analysis\AnalysisResult;
use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\TestCoverage;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\Confidence;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\Affected;
use Nexus\Impact\CastedModels;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\CodeChange;
use Nexus\Impact\NodeChange;
use Nexus\Impact\ProjectFacts;
use Nexus\Impact\SelectedTest;
use Nexus\Impact\TestSelection;
use Nexus\Project\ProjectLoader;

function blogAnalysis(): AnalysisResult
{
    static $analysis = null;

    return $analysis ??= services()->analyzer()->analyze(new ProjectLoader()->load(fixturePath('blog')));
}

/**
 * Selects the tests for the changes as impact does: through the coverage report of the blog
 * fixture and what the changes reach in its graph.
 */
function selectBlogTests(ChangeSet $changes): TestSelection
{
    $analysis = blogAnalysis();
    $coverage = services()->coverageReport()->read($analysis->project, $analysis->project->path('build/coverage-xml'), new Diagnostics()->scope('coverage'));
    $facts = projectFacts($analysis->graph, $analysis->classes, $analysis->project);
    $affected = services()->propagator()->propagate($changes, $analysis->graph, $analysis->classes, $facts);

    return services()->testSelector()->select($analysis, $changes, $affected, $coverage, $facts);
}

/**
 * @return list<string> each test as "name, confidence, because"
 */
function selected(TestSelection $selection): array
{
    return array_map(static fn(SelectedTest $selected): string => "{$selected->test->name}, {$selected->confidence->value}, {$selected->because}", $selection->tests);
}

function at(string $file, int $line): SourceLocation
{
    return new SourceLocation($file, $line);
}

it('picks the tests that ran a changed method', function (): void {
    $selection = selectBlogTests(new ChangeSet([CodeChange::inMethod('App\Services\PostPublisher', 'inbox', at('app/Services/PostPublisher.php', 18))]));

    expect(selected($selection))->toBe([
        'test_it_files_a_new_post_in_the_inbox, observed, ran App\Services\PostPublisher::inbox',
        'test_it_keeps_the_status#draft, observed, ran App\Services\PostPublisher::inbox',
        'test_it_keeps_the_status#published, observed, ran App\Services\PostPublisher::inbox',
    ])
        ->and($selection->files())->toBe(['tests/Unit/PostPublisherTest.php'])
        ->and($selection->untested)->toBe([]);
});

it('picks the tests that ran the class of a new method, and says no test ran the method', function (): void {
    $controller = 'App\Http\Controllers\PostController';
    $selection = selectBlogTests(new ChangeSet([
        CodeChange::inMethod($controller, 'archive', at('app/Http/Controllers/PostController.php', 45)),
        CodeChange::inMethod($controller, 'store', at('app/Http/Controllers/PostController.php', 24)),
    ]));

    expect(selected($selection))->toBe([
        "it lists the newest posts first, inferred, ran {$controller}, which has the new method archive",
        "it shows a post with its comments, inferred, ran {$controller}, which has the new method archive",
    ])
        ->and($selection->untested)->toBe(["{$controller}::archive", "{$controller}::store"]);
});

it('picks the tests that ran a class whose body changed, or an action the change reaches', function (): void {
    $selection = selectBlogTests(new ChangeSet([CodeChange::inBody('App\Models\Post', at('app/Models/Post.php', 12))]));

    expect(selected($selection))->toBe([
        'it lists the newest posts first, inferred, ran App\Http\Controllers\PostController::index, which the change in App\Models\Post reaches',
        'it shows a post with its comments, inferred, ran App\Http\Controllers\PostController::show, which the change in App\Models\Post reaches',
        'test_it_files_a_new_post_in_the_inbox, inferred, ran App\Models\Post, whose class body changed',
        'test_it_keeps_the_status#draft, inferred, ran App\Observers\PostObserver::saved, which the change in App\Models\Post reaches',
        'test_it_keeps_the_status#published, inferred, ran App\Observers\PostObserver::saved, which the change in App\Models\Post reaches',
    ])
        ->and($selection->untested)->toBe([]);
});

it('picks the tests that ran a class inheriting a new method, and says no test ran the method', function (): void {
    $selection = selectBlogTests(new ChangeSet([CodeChange::inMethod('App\Models\BaseModel', 'scopeRecent', at('app/Models/BaseModel.php', 11))]));

    expect(selected($selection))->toBe(['test_it_shortens_the_body, inferred, ran App\Models\Comment, which inherits the new method App\Models\BaseModel::scopeRecent'])
        ->and($selection->untested)->toBe(['App\Models\BaseModel::scopeRecent']);
});

it('says no test ran a class body only when no test ran the class or an action the change reaches', function (): void {
    $reached = selectBlogTests(new ChangeSet([CodeChange::inBody('App\Models\BaseModel', at('app/Models/BaseModel.php', 9))]));
    $unreached = selectBlogTests(new ChangeSet([
        CodeChange::inBody('App\Models\AuditLog', at('app/Models/AuditLog.php', 7)),
        CodeChange::inMethod('App\Http\Controllers\PostController', 'show', at('app/Http/Controllers/PostController.php', 33)),
    ]));

    expect(selected($reached))->toBe([
        'it shows a post with its comments, inferred, ran App\Http\Controllers\PostController::show, which the change in App\Models\BaseModel reaches',
        'test_it_shortens_the_body, inferred, ran App\Models\Comment, which inherits from App\Models\BaseModel',
    ])
        ->and($reached->untested)->toBe([])
        ->and($unreached->untested)->toBe(['App\Models\AuditLog']);
});

it('picks the tests that ran a changed migration, routes file or test file', function (): void {
    $selection = selectBlogTests(new ChangeSet(
        nodes: [new NodeChange(NodeId::migration('2024_01_10_000000_create_posts_table'), at('database/migrations/2024_01_10_000000_create_posts_table.php', 16))],
        unplaced: ['README.md', 'lang/en.json', 'resources/views/posts/show.blade.php', 'routes/web.php', 'tests/Feature/CommentTest.php', 'tests/Unit/ExampleTest.php', 'tests/Unit/PostPublisherTest.php'],
    ));

    expect(selected($selection))->toBe([
        'it lists the newest posts first, observed, ran database/migrations/2024_01_10_000000_create_posts_table.php',
        'it shows a post with its comments, observed, ran database/migrations/2024_01_10_000000_create_posts_table.php',
        'test_it_files_a_new_post_in_the_inbox, certain, is in tests/Unit/PostPublisherTest.php, which changed',
        'test_it_keeps_the_status#draft, certain, is in tests/Unit/PostPublisherTest.php, which changed',
        'test_it_keeps_the_status#published, certain, is in tests/Unit/PostPublisherTest.php, which changed',
    ])
        ->and($selection->unknownTestFiles)->toBe(['tests/Unit/ExampleTest.php'])
        ->and($selection->files())->toBe(['tests/Feature/PostTest.php', 'tests/Unit/ExampleTest.php', 'tests/Unit/PostPublisherTest.php'])
        ->and($selection->filter())->toBe('/^(?:Tests\\\\Feature\\\\PostTest::(?:it lists the newest posts first|it shows a post with its comments)|Tests\\\\Unit\\\\ExampleTest::.*|Tests\\\\Unit\\\\PostPublisherTest::(?:test_it_files_a_new_post_in_the_inbox|test_it_keeps_the_status))(?: with data set .*)?$/')
        ->and($selection->notCovered)->toBe(['lang/en.json', 'resources/views/posts/show.blade.php'])
        ->and($selection->untested)->toBe([]);
});

it('picks the tests that ran the action of a changed route, not every test that ran the routes file', function (): void {
    $selection = selectBlogTests(new ChangeSet(nodes: [
        new NodeChange(NodeId::action('App\Http\Controllers\PostController', 'show'), at('routes/web.php', 7)),
        new NodeChange(NodeId::action('App\Http\Controllers\PostController', 'store'), at('routes/api.php', 7)),
    ]));

    expect(selected($selection))->toBe(['it shows a post with its comments, observed, ran App\Http\Controllers\PostController::show, whose routes changed in routes/web.php'])
        ->and($selection->notCovered)->toBe([])
        ->and($selection->untested)->toBe(['App\Http\Controllers\PostController::store']);
});

it('picks the tests of a changed test class the project autoloads with its code', function (): void {
    $selection = selectBlogTests(new ChangeSet([CodeChange::inMethod('Tests\Unit\PostPublisherTest', 'statuses', at('tests/Unit/PostPublisherTest.php', 37))]));

    expect(selected($selection))->toHaveCount(3)
        ->and($selection->tests[0]->confidence->value)->toBe('certain')
        ->and($selection->notCovered)->toBe([]);
});

it('says which changed classes the coverage report does not cover, rather than that no test ran them', function (): void {
    $selection = selectBlogTests(new ChangeSet([CodeChange::inBody('App\Models\Category', at('app/Models/Category.php', 9))]));

    expect($selection->tests)->toBe([])
        ->and($selection->untested)->toBe([])
        ->and($selection->notCovered)->toBe(['app/Models/Category.php']);
});

it('counts a class body as run by a test of an action it reaches, even when another change reaches the action first', function (): void {
    $selection = selectBlogTests(new ChangeSet([
        CodeChange::inBody('App\Models\Tag', at('app/Models/Tag.php', 9)),
        CodeChange::inMethod('App\Http\Controllers\PostController', 'show', at('app/Http/Controllers/PostController.php', 33)),
    ]));

    expect(selected($selection))->toBe(['it shows a post with its comments, observed, ran App\Http\Controllers\PostController::show'])
        ->and($selection->untested)->toBe([]);
});

it('runs every test when a file every test can depend on changed', function (): void {
    $selection = selectBlogTests(new ChangeSet(unplaced: ['README.md', 'composer.lock', 'tests/Feature/ResourceTest.php', 'tests/Pest.php', 'tests/TestCase.php', 'tests/fixtures/posts.json', 'tests/Unit/PostPublisherTest.php']));

    expect($selection->runsEveryTest())->toBeTrue()
        ->and($selection->shared)->toBe(['composer.lock', 'tests/Feature/ResourceTest.php', 'tests/Pest.php', 'tests/TestCase.php', 'tests/fixtures/posts.json'])
        ->and($selection->files())->toBe(['tests/Unit/PostPublisherTest.php'])
        ->and($selection->unknownTestFiles)->toBe([])
        ->and($selection->notCovered)->toBe([]);
});

it('picks the tests that ran the implementations of a changed interface, which no report covers', function (): void {
    $selection = selectBlogTests(new ChangeSet([CodeChange::inBody('App\Contracts\TagRepository', at('app/Contracts/TagRepository.php', 9))]));

    expect(selected($selection))->toBe(['it shows a post with its comments, inferred, ran App\Repositories\EloquentTagRepository, which implements App\Contracts\TagRepository'])
        ->and($selection->notCovered)->toBe([]);
});

it('picks the tests that ran the classes that use a changed trait', function (?string $method, string $because): void {
    $root = temporaryProject([
        'app/Concerns/Sluggable.php' => "<?php\n\nnamespace App\\Concerns;\n\ntrait Sluggable\n{\n    protected string \$separator = '-';\n\n    public function slug() {}\n}\n",
        'app/Post.php' => "<?php\n\nnamespace App;\n\nclass Post\n{\n    use Concerns\\Sluggable;\n\n    public function title() {}\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $analysis = analysisResult($project, new Graph(), classes: $classes);
        $coverage = new TestCoverage(
            ['t1' => new CoveredTest('t1', 'it titles a post', 'tests/PostTest.php')],
            ['app\post::title' => ['t1']],
            ['app/Post.php' => ['t1'], 'app/Concerns/Sluggable.php' => []],
        );
        $calls = callGraph($project, $classes);
        $change = $method === null ? CodeChange::inBody('App\Concerns\Sluggable', at('app/Concerns/Sluggable.php', 7)) : CodeChange::inMethod('App\Concerns\Sluggable', $method, at('app/Concerns/Sluggable.php', 9));

        expect(selected(services()->testSelector()->select($analysis, new ChangeSet([$change]), [], $coverage, new ProjectFacts($calls, new CastedModels()))))->toBe(["it titles a post, inferred, {$because}"]);
    } finally {
        removeDirectory($root);
    }
})->with([
    'a property' => [null, 'ran App\Post, which uses App\Concerns\Sluggable'],
    'a method newer than the report' => ['slug', 'ran App\Post, which uses the new method App\Concerns\Sluggable::slug'],
]);

it('picks the tests that ran an action a trait of the controller declares', function (string $use, string $method): void {
    $root = temporaryProject([
        'app/Http/PostController.php' => "<?php\n\nnamespace App\\Http;\n\nclass PostController\n{\n    {$use}\n}\n",
        'app/Http/ListsPosts.php' => "<?php\n\nnamespace App\\Http;\n\ntrait ListsPosts\n{\n    public function {$method}() {}\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $action = new Node(NodeId::action('App\Http\PostController', 'index'), NodeKind::Action, 'App\Http\PostController@index', ['class' => 'App\Http\PostController', 'method' => 'index', 'in_project' => true]);
        $coverage = new TestCoverage(
            ['t1' => new CoveredTest('t1', 'it lists the posts', 'tests/PostTest.php')],
            ["app\\http\\listsposts::{$method}" => ['t1']],
            ['app/Http/ListsPosts.php' => ['t1']],
        );
        $calls = callGraph($project, $classes);
        $affected = [new Affected($action, Confidence::Inferred, ['code:App\Models\Post', $action->id->value], at('app/Models/Post.php', 9))];

        expect(selected(services()->testSelector()->select(analysisResult($project, new Graph(), classes: $classes), new ChangeSet(), $affected, $coverage, new ProjectFacts($calls, new CastedModels()))))
            ->toBe(["it lists the posts, inferred, ran App\\Http\\ListsPosts::{$method}, which the change in App\\Models\\Post reaches"]);
    } finally {
        removeDirectory($root);
    }
})->with([
    'under its own name' => ['use ListsPosts;', 'index'],
    'under the name an as gives' => ['use ListsPosts { all as index; }', 'all'],
]);

it('picks the tests that ran a job, a listener or a resource the change reaches', function (): void {
    $root = temporaryProject([
        'app/Jobs/SettlePayment.php' => "<?php\n\nnamespace App\\Jobs;\n\nclass SettlePayment\n{\n    public function handle() {}\n}\n",
        'app/Listeners/SendReceipt.php' => "<?php\n\nnamespace App\\Listeners;\n\nclass SendReceipt\n{\n    public function handle() {}\n}\n",
        'app/Http/Resources/ReceiptResource.php' => "<?php\n\nnamespace App\\Http\\Resources;\n\nclass ReceiptResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public function toArray(\$request) {}\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $job = new Node(NodeId::job('App\Jobs\SettlePayment'), NodeKind::Job, 'App\Jobs\SettlePayment', ['class' => 'App\Jobs\SettlePayment', 'method' => 'handle', 'methods' => ['handle'], 'in_project' => true]);
        $listener = new Node(NodeId::listener('App\Listeners\SendReceipt', 'handle'), NodeKind::Listener, 'App\Listeners\SendReceipt@handle', ['class' => 'App\Listeners\SendReceipt', 'method' => 'handle', 'methods' => ['handle'], 'in_project' => true]);
        $resource = new Node(NodeId::resource('App\Http\Resources\ReceiptResource'), NodeKind::Resource, 'App\Http\Resources\ReceiptResource', ['class' => 'App\Http\Resources\ReceiptResource', 'method' => 'toArray', 'methods' => ['toArray'], 'in_project' => true]);
        $coverage = new TestCoverage(
            [
                't1' => new CoveredTest('t1', 'it settles a payment', 'tests/PaymentTest.php'),
                't2' => new CoveredTest('t2', 'it sends a receipt', 'tests/ReceiptTest.php'),
                't3' => new CoveredTest('t3', 'it shows a receipt as JSON', 'tests/ReceiptApiTest.php'),
            ],
            ['app\jobs\settlepayment::handle' => ['t1'], 'app\listeners\sendreceipt::handle' => ['t2'], 'app\http\resources\receiptresource::toarray' => ['t3']],
            ['app/Jobs/SettlePayment.php' => ['t1'], 'app/Listeners/SendReceipt.php' => ['t2'], 'app/Http/Resources/ReceiptResource.php' => ['t3']],
        );
        $calls = callGraph($project, $classes);
        $affected = array_map(static fn(Node $node): Affected => new Affected($node, Confidence::Inferred, ['code:App\Services\Ledger::record', $node->id->value], at('app/Services/Ledger.php', 7)), [$job, $listener, $resource]);

        expect(selected(services()->testSelector()->select(analysisResult($project, new Graph(), classes: $classes), new ChangeSet(), $affected, $coverage, new ProjectFacts($calls, new CastedModels()))))->toBe([
            'it settles a payment, inferred, ran App\Jobs\SettlePayment::handle, which the change in App\Services\Ledger::record reaches',
            'it sends a receipt, inferred, ran App\Listeners\SendReceipt::handle, which the change in App\Services\Ledger::record reaches',
            'it shows a receipt as JSON, inferred, ran App\Http\Resources\ReceiptResource::toArray, which the change in App\Services\Ledger::record reaches',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('picks the tests that rendered a Livewire page the change reaches', function (): void {
    $root = temporaryProject([
        'app/Livewire/Dashboard.php' => "<?php\n\nnamespace App\\Livewire;\n\nclass Dashboard extends \\Livewire\\Component\n{\n    public function mount() {}\n\n    public function render() {}\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $page = new Node(NodeId::action('App\Livewire\Dashboard', '__invoke'), NodeKind::Action, 'App\Livewire\Dashboard@__invoke', ['class' => 'App\Livewire\Dashboard', 'method' => '__invoke', 'methods' => ['render', 'mount'], 'in_project' => true]);
        $coverage = new TestCoverage(
            ['t1' => new CoveredTest('t1', 'it shows the dashboard', 'tests/DashboardTest.php'), 't2' => new CoveredTest('t2', 'it mounts the dashboard', 'tests/DashboardTest.php')],
            ['app\livewire\dashboard::render' => ['t1'], 'app\livewire\dashboard::mount' => ['t1', 't2']],
            ['app/Livewire/Dashboard.php' => ['t1', 't2']],
        );
        $affected = [new Affected($page, Confidence::Inferred, ['code:App\Services\Stats::totals', $page->id->value], at('app/Services/Stats.php', 9))];

        expect(selected(services()->testSelector()->select(analysisResult($project, new Graph(), classes: $classes), new ChangeSet(), $affected, $coverage, new ProjectFacts(callGraph($project, $classes), new CastedModels()))))->toBe([
            'it shows the dashboard, inferred, ran App\Livewire\Dashboard::render, which the change in App\Services\Stats::totals reaches',
        ]);
    } finally {
        removeDirectory($root);
    }
});
