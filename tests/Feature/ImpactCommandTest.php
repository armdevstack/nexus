<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

beforeEach(function (): void {
    $this->project = temporaryDirectory();
    copyDirectory(fixturePath('blog'), $this->project);
    runGit($this->project, 'init', '-q', '-b', 'main');
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Start');
});

afterEach(function (): void {
    removeDirectory($this->project);
});

/**
 * @param array<string, string|bool> $input
 */
function impact(array $input): CommandTester
{
    $tester = new CommandTester(new Application()->find('impact'));
    $tester->execute($input, ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

/**
 * Orders tags by name in the tag repository, adds a fillable attribute to the post model and
 * edits the readme.
 */
/**
 * @return string the `--filter` that runs the tests the change of {@see changeBlog()} selects,
 *                as the command to run them quotes it for the shell
 */
function blogTestsFilter(): string
{
    return <<<'SHELL'
        '/^(?:Tests\\Feature\\PostTest::(?:it lists the newest posts first|it shows a post with its comments)|Tests\\Unit\\PostPublisherTest::(?:test_it_files_a_new_post_in_the_inbox|test_it_keeps_the_status))(?: with data set .*)?$/'
        SHELL;
}

function changeBlog(string $project): void
{
    $replace = static function (string $file, string $from, string $to) use ($project): void {
        $path = "{$project}/{$file}";
        file_put_contents($path, str_replace($from, $to, (string) file_get_contents($path)));
    };

    $replace('app/Repositories/EloquentTagRepository.php', '->tagIds($post))->get()', "->tagIds(\$post))->orderBy('name')->get()");
    $replace('app/Models/Post.php', "'status']", "'status', 'slug']");
    file_put_contents("{$project}/README.md", "# Blog\n");
}

it('shows what the changes since the base can affect, with the path from each change', function (): void {
    changeBlog($this->project);
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Base main',
            'Changed: 1 method, 1 class outside its methods, 1 other file.',
            'Routes 5 Actions 4 Jobs 0 Listeners 1 Resources 1 Models 1 Tables 0 Migrations 0',
            'GET /posts/{post} inferred EloquentTagRepository::forPost() (app/Repositories/EloquentTagRepository.php:14) → PostController@show',
            'App\Http\Resources\PostResource inferred model Post (app/Models/Post.php:12)',
            'GET /archived-posts inferred model Post (app/Models/Post.php:12) → ArchivedPostController@index',
            'App\Observers\PostObserver@saved inferred model Post (app/Models/Post.php:12)',
            'App\Models\Post certain changed at app/Models/Post.php:12',
            'Not traced',
            '* README.md',
            '[OK] 5 routes, 1 listener and 1 resource may be affected.',
        );
});

it('prints the changes and every affected node with its path as JSON', function (): void {
    changeBlog($this->project);
    $tester = impact(['path' => $this->project, '--base' => 'main', '--format' => 'json']);
    $report = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($report['base'])->toBe('main')
        ->and($report['summary'])->toBe(['routes' => 5, 'actions' => 4, 'jobs' => 0, 'listeners' => 1, 'resources' => 1, 'models' => 1, 'tables' => 0, 'migrations' => 0])
        ->and($report['changes'])->toBe([
            'code' => [
                ['class' => 'App\Models\Post', 'method' => null, 'scope' => 'body', 'location' => 'app/Models/Post.php:12'],
                ['class' => 'App\Repositories\EloquentTagRepository', 'method' => 'forPost', 'scope' => 'method', 'location' => 'app/Repositories/EloquentTagRepository.php:14'],
            ],
            'nodes' => [],
            'config' => [],
            'views' => [],
            'not_traced' => ['README.md'],
            'cosmetic' => [],
        ])
        ->and($report['affected'][2])->toBe([
            'id' => 'route:GET /posts/{post}',
            'kind' => 'route',
            'label' => 'GET /posts/{post}',
            'confidence' => 'inferred',
            'evidence' => 'app/Repositories/EloquentTagRepository.php:14',
            'path' => ['code:App\Repositories\EloquentTagRepository::forPost', 'action:App\Http\Controllers\PostController@show', 'route:GET /posts/{post}'],
        ])
        ->and($report['diagnostics'])->toHaveCount(11);
});

it('says so when nothing changed', function (): void {
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain('[OK] No changes since main.');
});

it('says so when no code changed', function (): void {
    $controller = "{$this->project}/app/Http/Controllers/PostController.php";
    file_put_contents($controller, str_replace(
        ["use App\\Models\\Post;\n", "    public function index()\n"],
        ["use App\\Models\\Post;\nuse App\\Models\\Tag;\n", "    /**\n     * The newest posts first.\n     */\n    public function index( )\n"],
        (string) file_get_contents($controller),
    ));
    $text = impact(['path' => $this->project, '--base' => 'main']);
    $json = impact(['path' => $this->project, '--base' => 'main', '--format' => 'json']);

    expect(flatten($text->getDisplay()))->toContain('[OK] No code changed since main: 1 file changed only in comments, layout or unused imports.')
        ->and(json_decode($json->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['changes']['cosmetic'])->toBe(['app/Http/Controllers/PostController.php']);
});

it('follows a changed route file to the routes it changes, and the tests of their actions', function (): void {
    $routes = "{$this->project}/routes/web.php";
    file_put_contents($routes, str_replace("'show']);", "'show'])->middleware('auth');", (string) file_get_contents($routes)));
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Changed: the routes of 1 action.',
            'GET /posts/{post} certain PostController@show (routes/web.php:7)',
            'App\Http\Controllers\PostController@show certain changed at routes/web.php:7',
            '[OK] 1 route may be affected.',
        )
        ->and($tester->getDisplay())->not->toContain('Not traced');
});

it('follows a changed config value to the actions that read it', function (): void {
    $controller = "{$this->project}/app/Http/Controllers/PostController.php";
    file_put_contents($controller, str_replace('->latest()->paginate()', "->latest()->paginate(config('blog.per_page'))", (string) file_get_contents($controller)));
    writeFiles($this->project, ['config/blog.php' => "<?php\n\nreturn [\n    'per_page' => 15,\n];\n"]);
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Paginate by config');
    writeFiles($this->project, ['config/blog.php' => "<?php\n\nreturn [\n    'per_page' => 30,\n];\n"]);
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Changed: 1 config value.',
            'GET /posts certain config blog.per_page (config/blog.php:4) → PostController@index',
            'GET /archived-posts certain config blog.per_page (config/blog.php:4) → ArchivedPostController@index',
            '[OK] 3 routes may be affected.',
        )
        ->and($tester->getDisplay())->not->toContain('Not traced');
});

/**
 * @return array<string, string> the views of the blog: the home page and a post, both in the
 *                               layout, which includes the footer; a post shows an alert
 */
function blogViews(string $footer = 'Blog'): array
{
    return [
        'resources/views/layouts/app.blade.php' => "<html>\n<body>\n    @yield('content')\n    @include('partials.footer')\n</body>\n</html>\n",
        'resources/views/partials/footer.blade.php' => "<footer>{$footer}</footer>\n",
        'resources/views/home.blade.php' => "@extends('layouts.app')\n\n@section('content')\n    <h1>Home</h1>\n@endsection\n",
        'resources/views/posts/show.blade.php' => "@extends('layouts.app')\n\n@section('content')\n    <x-alert />\n    <h1>{{ \$post->title }}</h1>\n@endsection\n",
        'resources/views/components/alert.blade.php' => "<div class=\"alert\">Draft</div>\n",
    ];
}

it('follows a changed view to the actions that render it, itself or through the views that render it', function (): void {
    writeFiles($this->project, blogViews());
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Add the views');
    writeFiles($this->project, [...blogViews('Blog, since 2024'), 'resources/views/components/alert.blade.php' => "{{-- Shown on drafts only --}}\n<div class=\"alert\">Draft</div>\n"]);
    file_put_contents("{$this->project}/resources/views/posts/show.blade.php", str_replace('<h1>', '<h1 class="title">', (string) file_get_contents("{$this->project}/resources/views/posts/show.blade.php")));
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Changed: 2 views, 1 file without code changes.',
            'GET / inferred view partials.footer (resources/views/partials/footer.blade.php:1) → view layouts.app → view home → HomeController@__invoke',
            'GET /posts/{post} certain view posts.show (resources/views/posts/show.blade.php:5) → PostController@show',
            '[OK] 2 routes may be affected.',
        )
        ->and($tester->getDisplay())->not->toContain('Not traced');
});

it('follows changed code of a class component to the actions that render the views that use it', function (): void {
    $alert = static fn(string $label): string => "<?php\n\nnamespace App\\View\\Components;\n\nuse Illuminate\\View\\Component;\n\nclass Alert extends Component\n{\n    public function render()\n    {\n        return view('components.alert');\n    }\n\n    public function label(): string\n    {\n        return '{$label}';\n    }\n}\n";
    writeFiles($this->project, [...blogViews(), 'app/View/Components/Alert.php' => $alert('Draft')]);
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Add the views');
    writeFiles($this->project, ['app/View/Components/Alert.php' => $alert('Draft post')]);
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Changed: 1 method.',
            'GET /posts/{post} inferred Alert::label() (app/View/Components/Alert.php:16) → view posts.show → PostController@show',
            '[OK] 1 route may be affected.',
        );
});

it('follows changed code of a Livewire component to the actions that render the views that embed it', function (): void {
    $newsletter = static fn(string $title): string => "<?php\n\nnamespace App\\Livewire;\n\nuse Livewire\\Component;\n\nclass Newsletter extends Component\n{\n    public function render()\n    {\n        return view('livewire.newsletter');\n    }\n\n    protected function title(): string\n    {\n        return '{$title}';\n    }\n}\n";
    writeFiles($this->project, [
        ...blogViews(),
        'resources/views/home.blade.php' => "@extends('layouts.app')\n\n@section('content')\n    <livewire:newsletter />\n@endsection\n",
        'resources/views/livewire/newsletter.blade.php' => "<form>{{ \$this->title() }}</form>\n",
        'app/Livewire/Newsletter.php' => $newsletter('News'),
    ]);
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Add the newsletter');
    writeFiles($this->project, ['app/Livewire/Newsletter.php' => $newsletter('Weekly news')]);
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Changed: 1 method.',
            'GET / inferred Newsletter::title() (app/Livewire/Newsletter.php:16) → view home → HomeController@__invoke',
            '[OK] 1 route may be affected.',
        );
});

it('follows changed code the PHP of a view calls to the actions that render the view', function (): void {
    $stats = static fn(string $label): string => "<?php\n\nnamespace App\\Support;\n\nclass Stats\n{\n    public function summary(): string\n    {\n        return '{$label}';\n    }\n}\n";
    writeFiles($this->project, [...blogViews('{{ $stats->summary() }}'), 'app/Support/Stats.php' => $stats('posts')]);
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Add the stats');
    writeFiles($this->project, ['app/Support/Stats.php' => $stats('articles')]);
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Changed: 1 method.',
            'GET / inferred Stats::summary() (app/Support/Stats.php:9) → view partials.footer → view layouts.app → view home → HomeController@__invoke',
            'GET /posts/{post} inferred Stats::summary() (app/Support/Stats.php:9) → view partials.footer → view layouts.app → view posts.show → PostController@show',
            '[OK] 2 routes may be affected.',
        );
});

it('follows changed code of a Livewire component a route shows as a page to the route, sure of what the page runs', function (): void {
    $routes = json_decode((string) file_get_contents("{$this->project}/storage/routes.json"), true, flags: JSON_THROW_ON_ERROR);
    $page = static fn(string $title, string $since): string => "<?php\n\nnamespace App\\Livewire;\n\nuse Livewire\\Component;\n\nclass Newsletter extends Component\n{\n    public string \$title = '';\n\n    public function mount(): void\n    {\n        \$this->title = '{$title}';\n    }\n\n    public function render()\n    {\n        return view('livewire.newsletter', ['since' => \$this->since()]);\n    }\n\n    private function since(): string\n    {\n        return '{$since}';\n    }\n}\n";
    writeFiles($this->project, [
        'storage/routes.json' => json_encode([...(array) $routes, ['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'newsletter', 'name' => null, 'action' => 'App\Livewire\Newsletter', 'middleware' => ['web']]], JSON_THROW_ON_ERROR),
        'resources/views/livewire/newsletter.blade.php' => "<h1>{{ \$title }}, since {{ \$since }}</h1>\n",
        'app/Livewire/Newsletter.php' => $page('News', '2024'),
    ]);
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Add the newsletter page');
    writeFiles($this->project, ['app/Livewire/Newsletter.php' => $page('Weekly news', '2024')]);
    $mount = impact(['path' => $this->project, '--base' => 'main']);
    writeFiles($this->project, ['app/Livewire/Newsletter.php' => $page('News', '2025')]);
    $since = impact(['path' => $this->project, '--base' => 'main']);

    expect(flatten($mount->getDisplay()))->toContain(
        'Changed: 1 method.',
        'GET /newsletter certain Newsletter::mount() (app/Livewire/Newsletter.php:13) → Newsletter@__invoke',
        '[OK] 1 route may be affected.',
    )
        ->and(flatten($since->getDisplay()))->toContain(
            'Changed: 1 method.',
            'GET /newsletter certain Newsletter::since() (app/Livewire/Newsletter.php:23) → Newsletter@__invoke',
            '[OK] 1 route may be affected.',
        );
});

it('reads the source only with --static and says that no route can show', function (): void {
    changeBlog($this->project);
    $tester = impact(['path' => $this->project, '--base' => 'main', '--static' => true]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'No routes were collected, so no route can show as affected.',
            'Routes 0 Actions 0 Jobs 0 Listeners 1 Resources 1 Models 1',
            '[OK] 0 routes, 1 listener and 1 resource may be affected.',
        );
});

it('asks for a base revision or for named changes, and not for both', function (array $options): void {
    $tester = impact(['path' => $this->project, ...$options]);

    expect($tester->getStatusCode())->toBe(Command::INVALID)
        ->and(flatten($tester->getErrorOutput()))->toContain(
            '[ERROR] Name the revision to measure the changes from with --base, for example --base=main, or the changes not made yet with --of, '
            . 'for example --of=App\Models\Post::publish; not both.',
        );
})->with([
    'none' => [[]],
    'an empty base' => [['--base' => '']],
    'an empty name' => [['--of' => ['']]],
    'both' => [['--base' => 'main', '--of' => ['App\Models\Post']]],
]);

it('shows what changes named before they are made can affect, without a base', function (): void {
    $tester = impact(['path' => $this->project, '--of' => ['App\Repositories\EloquentTagRepository::forPost', 'comments']]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getErrorOutput())->toBe('')
        ->and(flatten($tester->getDisplay()))
        ->toContain('Changes named, not made yet')
        ->not->toContain('Base')
        ->toContain('Changed: 1 method, 1 table.')
        ->toContain('GET /posts/{post} inferred EloquentTagRepository::forPost() (app/Repositories/EloquentTagRepository.php:12) → PostController@show')
        ->toContain('App\Models\Comment inferred table comments (database/migrations/2024_02_02_000000_create_comments_table.php:12)');
});

it('writes named changes into the JSON report with no base, and into Markdown under their own title', function (): void {
    $json = impact(['path' => $this->project, '--of' => ['posts.title'], '--format' => 'json']);
    $markdown = impact(['path' => $this->project, '--of' => ['posts.title'], '--format' => 'markdown']);
    $report = json_decode($json->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($json->getStatusCode())->toBe(Command::SUCCESS)
        ->and($report['base'])->toBeNull()
        ->and($report['changes']['nodes'])->toBe([['node' => 'table:posts', 'location' => 'database/migrations/2024_01_10_000000_create_posts_table.php:14']])
        ->and(array_column($report['affected'], 'id'))->toContain('model:App\Models\Post', 'action:App\Http\Controllers\PostController@show')
        ->and($markdown->getDisplay())->toStartWith("### Nexus for Laravel: impact of changes named, not made yet\n");
});

it('lists the tests that ran the code a named change is in', function (): void {
    $tester = impact(['path' => $this->project, '--of' => ['App\Repositories\EloquentTagRepository::forPost'], '--coverage' => "{$this->project}/build/coverage-xml"]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'it shows a post with its comments tests/Feature/PostTest.php observed ran App\Repositories\EloquentTagRepository::forPost',
            '[OK] 1 route may be affected. 1 test to run.',
        );
});

it('reports a named change that names nothing it read', function (): void {
    $tester = impact(['path' => $this->project, '--of' => ['App\Models\Invoice']]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(flatten($tester->getErrorOutput()))->toContain('[ERROR] Nexus read no class, method or node App\Models\Invoice in the project.');
});

it('asks for the directory of the coverage report when --coverage is empty', function (): void {
    $tester = impact(['path' => $this->project, '--base' => 'main', '--coverage' => '']);

    expect($tester->getStatusCode())->toBe(Command::INVALID)
        ->and(flatten($tester->getErrorOutput()))->toContain('Name the directory of the coverage report with --coverage, for example --coverage=build/coverage-xml.');
});

it('reports a base revision git does not know', function (): void {
    $tester = impact(['path' => $this->project, '--base' => 'nowhere']);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('git diff exited with code 128');
});

it('lists the tests that ran the changed code, read from a coverage report, and the command that runs just those', function (): void {
    changeBlog($this->project);
    $filter = blogTestsFilter();
    $tester = impact(['path' => $this->project, '--base' => 'main', '--coverage' => "{$this->project}/build/coverage-xml"]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Tests to run',
            'it lists the newest posts first tests/Feature/PostTest.php inferred ran App\Http\Controllers\PostController::index, which the change in App\Models\Post reaches',
            'it shows a post with its comments tests/Feature/PostTest.php observed ran App\Repositories\EloquentTagRepository::forPost',
            'test_it_files_a_new_post_in_the_inbox tests/Unit/PostPublisherTest.php inferred ran App\Models\Post, whose class body changed',
            'test_it_keeps_the_status#draft tests/Unit/PostPublisherTest.php inferred ran App\Observers\PostObserver::saved, which the change in App\Models\Post reaches',
            "Run them: php artisan test tests/Feature/PostTest.php tests/Unit/PostPublisherTest.php --filter {$filter}",
            '5 tests to run.',
        );
});

it('writes the tests to run into the JSON report', function (): void {
    changeBlog($this->project);
    $tester = impact(['path' => $this->project, '--base' => 'main', '--format' => 'json', '--coverage' => "{$this->project}/build/coverage-xml"]);
    $tests = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR)['tests'];

    expect($tests['files'])->toBe(['tests/Feature/PostTest.php', 'tests/Unit/PostPublisherTest.php'])
        ->and($tests['filter'])->toBe(substr(blogTestsFilter(), 1, -1))
        ->and($tests['run'][1])->toBe([
            'id' => 'P\Tests\Feature\PostTest::__pest_evaluable_it_shows_a_post_with_its_comments',
            'name' => 'it shows a post with its comments',
            'file' => 'tests/Feature/PostTest.php',
            'confidence' => 'observed',
            'because' => 'ran App\Repositories\EloquentTagRepository::forPost',
        ])
        ->and(array_column($tests['run'], 'because', 'name'))->toBe([
            'it lists the newest posts first' => 'ran App\Http\Controllers\PostController::index, which the change in App\Models\Post reaches',
            'it shows a post with its comments' => 'ran App\Repositories\EloquentTagRepository::forPost',
            'test_it_files_a_new_post_in_the_inbox' => 'ran App\Models\Post, whose class body changed',
            'test_it_keeps_the_status#draft' => 'ran App\Observers\PostObserver::saved, which the change in App\Models\Post reaches',
            'test_it_keeps_the_status#published' => 'ran App\Observers\PostObserver::saved, which the change in App\Models\Post reaches',
        ])
        ->and($tests['untested'])->toBe([])
        ->and($tests['not_covered'])->toBe([]);
});

it('reads the report nexus coverage wrote when --coverage names none', function (): void {
    changeBlog($this->project);
    mkdir("{$this->project}/.nexus/coverage", 0o755, true);
    copyDirectory("{$this->project}/build/coverage-xml", "{$this->project}/.nexus/coverage");
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain('Tests to run', 'Run them: php artisan test tests/Feature/PostTest.php tests/Unit/PostPublisherTest.php --filter ' . blogTestsFilter(), '5 tests to run.')
        ->not->toContain('.nexus/coverage/index.xml');
});

it('prefers the report --coverage names to the one nexus coverage wrote', function (): void {
    changeBlog($this->project);
    writeFiles($this->project, ['.nexus/coverage/index.xml' => '<phpunit xmlns="https://schema.phpunit.de/coverage/1.0"><project source="/elsewhere"/></phpunit>']);
    $named = impact(['path' => $this->project, '--base' => 'main', '--coverage' => "{$this->project}/build/coverage-xml"]);
    $default = impact(['path' => $this->project, '--base' => 'main']);

    expect($named->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($named->getDisplay()))->toContain('5 tests to run.')
        ->and($default->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($default->getErrorOutput()))->toContain('None of the files the coverage report names, under /elsewhere, is in this project.');
});

it('lists no tests when there is no coverage report', function (): void {
    changeBlog($this->project);
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getDisplay())->not->toContain('Tests to run');
});

it('reports a coverage directory that holds no report', function (): void {
    $tester = impact(['path' => $this->project, '--base' => 'main', '--coverage' => "{$this->project}/build"]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('build holds no index.xml.');
});

it('says to run every test when the base test case changed', function (): void {
    changeBlog($this->project);
    file_put_contents("{$this->project}/tests/TestCase.php", str_replace("{\n}", "{\n    protected \$seed = true;\n}", (string) file_get_contents("{$this->project}/tests/TestCase.php")));
    $tester = impact(['path' => $this->project, '--base' => 'main', '--coverage' => "{$this->project}/build/coverage-xml"]);

    expect(flatten($tester->getDisplay()))->toContain(
        'Every test is to run: these changed files can change what any test does: * tests/TestCase.php',
        'Run them: php artisan test Not traced',
        'Every test is to run. Measured in',
    );
});

it('shows the jobs, the listeners and the resources a change can affect, and the actions that hand work to them', function (): void {
    writeFiles($this->project, [
        'app/Models/Tag.php' => "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass Tag extends Model\n{\n    protected \$fillable = ['name'];\n}\n",
        'app/Listeners/RecordPublication.php' => str_replace("'post.published']", "'post.published', 'post' => \$event->post->id]", (string) file_get_contents("{$this->project}/app/Listeners/RecordPublication.php")),
    ]);
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Routes 2 Actions 2 Jobs 1 Listeners 1 Resources 1 Models 1 Tables 0 Migrations 0',
            'POST /posts inferred RecordPublication::handle() (app/Listeners/RecordPublication.php:12) → PostController@store',
            'App\Jobs\RefreshTagCounts inferred model Tag (app/Models/Tag.php:9)',
            'App\Listeners\RecordPublication@handle certain RecordPublication::handle() (app/Listeners/RecordPublication.php:12)',
            'App\Http\Resources\TagSummary inferred model Tag (app/Models/Tag.php:9)',
            '[OK] 2 routes, 1 job, 1 listener and 1 resource may be affected.',
        );
});

it('lists the API resources a change reaches, with the routes of the actions that send them', function (): void {
    $routes = json_decode((string) file_get_contents("{$this->project}/storage/routes.json"), true, flags: JSON_THROW_ON_ERROR);
    $api = static fn(string $uri, string $method): array => ['domain' => null, 'method' => 'GET|HEAD', 'uri' => $uri, 'name' => null, 'action' => "App\\Http\\Controllers\\Api\\PostApiController@{$method}", 'middleware' => ['api']];
    writeFiles($this->project, [
        'storage/routes.json' => json_encode([...(array) $routes, $api('api/posts', 'index'), $api('api/posts/{post}', 'show')], JSON_THROW_ON_ERROR),
        'app/Http/Controllers/Api/PostApiController.php' => "<?php\n\nnamespace App\\Http\\Controllers\\Api;\n\nuse App\\Models\\Post;\n\n"
            . "class PostApiController\n{\n    public function index()\n    {\n        return Post::latest()->get()->toResourceCollection();\n    }\n\n"
            . "    public function show(Post \$post)\n    {\n        return \$post->toResource();\n    }\n}\n",
    ]);
    runGit($this->project, 'add', '.');
    runGit($this->project, 'commit', '-q', '-m', 'Serve posts as JSON');
    rewrite($this->project, 'app/Http/Resources/PostResource.php', "'title' => \$this->title,", "'title' => \$this->title,\n            'slug' => \$this->slug,");
    $tester = impact(['path' => $this->project, '--base' => 'main']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Changed: 1 method.',
            'Routes 2 Actions 2 Jobs 0 Listeners 0 Resources 1 Models 0 Tables 0 Migrations 0',
            'GET /api/posts inferred PostResource::toArray() (app/Http/Resources/PostResource.php:15) → PostApiController@index',
            'GET /api/posts/{post} inferred PostResource::toArray() (app/Http/Resources/PostResource.php:15) → PostApiController@show',
            'App\Http\Resources\PostResource certain PostResource::toArray() (app/Http/Resources/PostResource.php:15)',
            '[OK] 2 routes and 1 resource may be affected.',
        );
});

it('follows a change in an observer to the actions whose code saves the model, and to the tests that ran it', function (): void {
    writeFiles($this->project, [
        'app/Observers/PostObserver.php' => str_replace('->id}");', "->id}\");\n        Cache::forget('posts.latest');", (string) file_get_contents("{$this->project}/app/Observers/PostObserver.php")),
    ]);
    $tester = impact(['path' => $this->project, '--base' => 'main', '--coverage' => "{$this->project}/build/coverage-xml"]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain(
            'Changed: 1 method.',
            'Routes 1 Actions 1 Jobs 0 Listeners 1 Resources 0 Models 0',
            'POST /posts inferred PostObserver::saved() (app/Observers/PostObserver.php:13) → PostController@store',
            'App\Observers\PostObserver@saved certain PostObserver::saved() (app/Observers/PostObserver.php:13)',
            'test_it_keeps_the_status#draft tests/Unit/PostPublisherTest.php observed ran App\Observers\PostObserver::saved',
            '[OK] 1 route and 1 listener may be affected. 4 tests to run.',
        );
});

it('writes the impact as Markdown for a pull request comment', function (): void {
    changeBlog($this->project);
    $tester = impact(['path' => $this->project, '--base' => 'main', '--format' => 'markdown', '--coverage' => "{$this->project}/build/coverage-xml"]);
    $markdown = $tester->getDisplay();

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($markdown)->toStartWith("### Nexus for Laravel: impact of the changes since `main`\n\nChanged: 1 method, 1 class outside its methods, 1 other file.\n")
        ->toContain(
            "| Routes | Actions | Jobs | Listeners | Resources | Models | Tables | Migrations |\n| ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |\n| 5 | 4 | 0 | 1 | 1 | 1 | 0 | 0 |\n\n5 routes, 1 listener and 1 resource may be affected. 5 tests to run.\n",
            "<summary>Resources (1)</summary>\n",
            "| `App\\Http\\Resources\\PostResource` | inferred | `model Post (app/Models/Post.php:12)` |\n",
            "<details>\n<summary>Routes (5)</summary>\n\n| Route | Confidence | Because |\n| --- | --- | --- |\n| `GET /archived-posts` | inferred | `model Post (app/Models/Post.php:12) → ArchivedPostController@index` |\n",
            "<summary>Listeners (1)</summary>\n",
            "| `App\\Observers\\PostObserver@saved` | inferred | `model Post (app/Models/Post.php:12)` |\n",
            "| `App\\Models\\Post` | certain | `changed at app/Models/Post.php:12` |\n",
            "#### Tests to run\n\n5 tests to run.\n\n```shell\nphp artisan test tests/Feature/PostTest.php tests/Unit/PostPublisherTest.php --filter " . blogTestsFilter() . "\n```\n",
            "| `it shows a post with its comments` | `tests/Feature/PostTest.php` | observed | `ran App\\Repositories\\EloquentTagRepository::forPost` |\n",
            "#### Not traced\n\nNexus cannot follow every change in these files yet:\n\n- `README.md`\n",
        )
        ->toEndWith('<sub>Nexus for Laravel ' . Application::VERSION . "</sub>\n")
        ->not->toContain('Measured in');
});

it('writes names from the project as code in Markdown, so nothing in them becomes a link, HTML or a mention', function (): void {
    writeFiles($this->project, ['notes/<img src=x> @team [x](https:evil) `x`.md' => "# Notes\n"]);
    $tester = impact(['path' => $this->project, '--base' => 'main', '--format' => 'markdown']);

    expect($tester->getDisplay())->toContain("- ``notes/<img src=x> @team [x](https:evil) `x`.md``\n");
});

it('says in Markdown when nothing changed', function (): void {
    $tester = impact(['path' => $this->project, '--base' => 'main', '--format' => 'markdown']);

    expect($tester->getDisplay())->toBe("### Nexus for Laravel: impact of the changes since `main`\n\nNo changes.\n\n<sub>Nexus for Laravel " . Application::VERSION . "</sub>\n");
});
