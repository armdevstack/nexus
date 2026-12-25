<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The file of the framework that gives the aliases of its middleware, as an installed Laravel
 * has it.
 */
const FRAMEWORK_ALIASES = 'vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php';

beforeEach(function (): void {
    $this->project = temporaryDirectory();
    copyDirectory(fixturePath('blog'), $this->project);
    writeFiles($this->project, [FRAMEWORK_ALIASES => <<<'PHP'
        <?php

        namespace Illuminate\Foundation\Configuration;

        class Middleware
        {
            protected function defaultAliases()
            {
                return [
                    'auth' => \Illuminate\Auth\Middleware\Authenticate::class,
                    'can' => \Illuminate\Auth\Middleware\Authorize::class,
                ];
            }
        }
        PHP]);
});

afterEach(function (): void {
    removeDirectory($this->project);
});

/**
 * Runs the rules command on the project, whose nexus.json sets the rules.
 *
 * @param list<array<string, mixed>>|string|null $rules the rules, the settings file as it is,
 *                                                      or null for no settings file
 * @param array<string, mixed> $input the options of the run
 */
function runRules(string $project, array|string|null $rules, array $input = []): CommandTester
{
    if ($rules !== null) {
        file_put_contents("{$project}/nexus.json", is_string($rules) ? $rules : json_encode(['rules' => $rules], JSON_THROW_ON_ERROR));
    }

    $tester = new CommandTester(new Application()->find('rules'));
    $tester->execute(['path' => $project, ...$input], ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

/**
 * A rule the blog breaks: the route that stores a post writes posts behind `auth` alone.
 */
const POLICY_RULE = ['name' => 'post-writes-need-a-policy', 'routes' => ['writes' => ['posts']], 'require' => ['middleware' => ['can:*']]];

/**
 * A rule the blog keeps: every route that answers POST is behind `auth`.
 */
const AUTH_RULE = ['name' => 'posts-need-a-login', 'routes' => ['methods' => ['POST']], 'require' => ['middleware' => ['auth']]];

it('lists the routes that break a rule, with the action and the write that makes the rule about each', function (): void {
    $tester = runRules($this->project, [POLICY_RULE, AUTH_RULE]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getDisplay()))
        ->toContain('post-writes-need-a-policy -------------------------')
        ->toContain('Route Without Action Because it')
        ->toContain('POST /posts the middleware can:* app/Http/Controllers/PostController.php:22 writes App\Models\Post at app/Http/Controllers/PostController.php:24')
        ->toContain('[NOTE] The rule post-writes-need-a-policy asks what the code of a route')
        ->toContain('Nexus cannot tell of 2 routes whose actions are')
        ->toContain('[ERROR] 1 route of 8 breaks 1 rule of 2.')
        ->not->toContain('posts-need-a-login');
});

it('passes when every route keeps every rule', function (): void {
    $tester = runRules($this->project, [AUTH_RULE]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getErrorOutput())->toBe('')
        ->and(flatten($tester->getDisplay()))->toContain('[OK] The 8 routes of the project keep its 1 rule.');
});

it('prints the violations as JSON', function (): void {
    $tester = runRules($this->project, [POLICY_RULE, AUTH_RULE], ['--format' => 'json']);
    $report = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($report['summary'])->toBe(['routes' => 8, 'rules' => 2, 'violations' => 1])
        ->and($report['rules'])->toBe(['post-writes-need-a-policy', 'posts-need-a-login'])
        ->and($report['violations'])->toBe([[
            'rule' => 'post-writes-need-a-policy',
            'route' => 'route:POST /posts',
            'action' => 'action:App\Http\Controllers\PostController@store',
            'location' => 'app/Http/Controllers/PostController.php:22',
            'missing' => ['the middleware can:*'],
            'because' => [
                'source' => 'action:App\Http\Controllers\PostController@store',
                'target' => 'model:App\Models\Post',
                'kind' => 'writes',
                'confidence' => 'certain',
                'evidence' => 'app/Http/Controllers/PostController.php:24',
            ],
            'message' => 'POST /posts writes App\Models\Post without the middleware can:*.',
        ]])
        ->and($report['notes'])->toHaveCount(1)
        ->and($report['warnings'])->toBe([]);
});

it('prints the violations as GitHub annotations on the line of each action', function (): void {
    $tester = runRules($this->project, [POLICY_RULE], ['--format' => 'github']);
    $lines = explode("\n", trim($tester->getDisplay()));

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($lines[0])->toEndWith('app/Http/Controllers/PostController.php,line=22,title=post-writes-need-a-policy::POST /posts writes App\Models\Post without the middleware can:*.%0AIt writes App\Models\Post at app/Http/Controllers/PostController.php:24.')
        ->and($lines[0])->toStartWith('::error file=')
        ->and($lines[1])->toStartWith('::notice title=rules%3A not checked::The rule post-writes-need-a-policy asks')
        ->and($lines[2])->toBe('1 route of 8 breaks 1 rule of 1.');
});

it('holds a rule about a model the code only reaches through other classes, and says so', function (): void {
    $tester = runRules($this->project, [['name' => 'categories', 'routes' => ['writes' => ['App\Models\PinnedCategory']], 'require' => ['middleware' => ['can:*']]]]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getDisplay()))->toContain('writes App\Models\PinnedCategory at app/Services/PostPublisher.php:23, inferred through the code it calls');
});

it('holds a rule that requires authorization until the code of the action asks whether the user may', function (): void {
    $rule = ['name' => 'post-writes-are-authorized', 'routes' => ['writes' => ['posts']], 'require' => ['authorization' => true]];
    $before = runRules($this->project, [$rule]);
    rewrite($this->project, 'app/Http/Controllers/PostController.php', '$post = Post::query()->create(request()->all());', "\\Illuminate\\Support\\Facades\\Gate::authorize('create', Post::class);\n        \$post = Post::query()->create(request()->all());");
    $after = runRules($this->project, [$rule]);

    expect($before->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($before->getDisplay()))->toContain('POST /posts authorization, by a can middleware or in its code app/Http/Controllers/PostController.php:22')
        ->and($after->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($after->getDisplay()))->toContain('[OK] The 8 routes of the project keep its 1 rule.');
});

it('matches a middleware by its alias where artisan route:list prints its class, as Laravel resolves aliases', function (): void {
    $routes = file_get_contents("{$this->project}/storage/routes.json");
    file_put_contents("{$this->project}/storage/routes.json", str_replace('"auth"', '"Illuminate\\\\Auth\\\\Middleware\\\\Authenticate"', (string) $routes));
    $withFramework = runRules($this->project, [AUTH_RULE]);
    unlink("{$this->project}/" . FRAMEWORK_ALIASES);
    $withoutFramework = runRules($this->project, [AUTH_RULE]);

    expect($withoutFramework->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($withoutFramework->getDisplay()))
        ->toContain('POST /posts the middleware auth')
        ->toContain('[NOTE] Nexus found no vendor/laravel/framework to read the aliases Laravel ! gives its middleware from')
        ->and($withFramework->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($withFramework->getDisplay()))->toContain('[OK] The 8 routes of the project keep its 1 rule.');
});

it('does not run without rules, or with rules it cannot read', function (array|string|null $rules, string $error): void {
    $tester = runRules($this->project, $rules);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(flatten($tester->getErrorOutput()))->toContain($error);
})->with([
    'no settings file' => [null, '[ERROR] The project sets no rules: give them under "rules" in nexus.json at its root.'],
    'settings without rules' => ['{"check": {}}', '[ERROR] The project sets no rules'],
    'a rule that requires nothing' => [[['name' => 'a']], 'the rule "a" requires nothing; give require.middleware, require.any-middleware or require.authorization.'],
    'a file that is no JSON' => ['{"rules": ', 'Cannot read the settings in'],
]);

it('says that there is nothing to hold the rules against when no route was collected', function (): void {
    $root = temporaryProject(modelFiles(['Post' => 'class Post extends Model {}']));

    try {
        $tester = runRules($root, [AUTH_RULE]);
    } finally {
        removeDirectory($root);
    }

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(flatten($tester->getErrorOutput()))->toContain('[ERROR] No route was collected, so there is nothing to hold the rules against.');
});

it('refuses a format it does not have, and a directory that is no Laravel project', function (): void {
    $format = runRules($this->project, [AUTH_RULE], ['--format' => 'xml']);
    $directory = runRules(sys_get_temp_dir(), null);

    expect($format->getStatusCode())->toBe(Command::INVALID)
        ->and(flatten($format->getErrorOutput()))->toContain('[ERROR] The --format option must be "text" or "json" or "github".')
        ->and($directory->getStatusCode())->toBe(Command::FAILURE);
});

it('leaves the rules to the rules command: check reads the same file without them', function (): void {
    runRules($this->project, [POLICY_RULE]);
    $tester = new CommandTester(new Application()->find('check'));
    $tester->execute(['path' => $this->project], ['decorated' => false, 'capture_stderr_separately' => true]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getErrorOutput())->toBe('');
});
