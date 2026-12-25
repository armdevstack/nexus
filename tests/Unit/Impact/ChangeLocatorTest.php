<?php

declare(strict_types=1);

use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\CodeChange;
use Nexus\Impact\ConfigChange;
use Nexus\Impact\Diff\UnifiedDiff;
use Nexus\Impact\GitChangeSource;
use Nexus\Impact\NodeChange;
use Nexus\Impact\ViewChange;
use Nexus\Project\BoundedCommand;
use Nexus\Project\Git;

function invoiceClass(): string
{
    return <<<'PHP'
        <?php

        namespace App;

        use App\Models\Model;

        class Invoice extends Model
        {
            protected $casts = ['total' => 'integer'];

            public function total(): int
            {
                return $this->total;
            }

            public function lines()
            {
                return $this->hasMany(Line::class);
            }
        }

        PHP;
}

function invoicesMigration(string $column = '$table->id();'): string
{
    return <<<PHP
        <?php

        use Illuminate\\Database\\Migrations\\Migration;
        use Illuminate\\Database\\Schema\\Blueprint;
        use Illuminate\\Support\\Facades\\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('invoices', function (Blueprint \$table) {
                    {$column}
                });
            }
        };

        PHP;
}

function totalTrait(): string
{
    return <<<'PHP'
        <?php

        namespace App\Concerns;

        trait HasTotal
        {
            protected int $cents = 0;

            public function total(): int
            {
                return $this->cents;
            }

            abstract public function currency(): string;
        }

        PHP;
}

function payableInterface(): string
{
    return <<<'PHP'
        <?php

        namespace App\Contracts;

        interface Payable
        {
            public const string CURRENCY = 'EUR';

            public function pay(): void;
        }

        PHP;
}

function statusEnum(): string
{
    return <<<'PHP'
        <?php

        namespace App;

        enum Status: string
        {
            case Open = 'open';

            case Paid = 'paid';

            public function label(): string
            {
                return ucfirst($this->value);
            }
        }

        PHP;
}

/**
 * The config of the invoices project.
 */
function appConfig(string $timezone = "'timezone' => 'UTC',", string $mail = "'from' => 'billing@example.com',\n        'reply_to' => null,"): string
{
    return "<?php\n\nreturn [\n    'name' => env('APP_NAME', 'Invoices'),\n    {$timezone}\n    'mail' => [\n        {$mail}\n    ],\n];\n";
}

/**
 * The view of an invoice.
 */
function invoiceView(string $title = '<h1>{{ $invoice->number }}</h1>'): string
{
    return "@extends('layouts.app')\n\n@section('content')\n    {$title}\n    <x-money :amount=\"\$invoice->total\" />\n@endsection\n";
}

/**
 * The routes of the invoices project.
 *
 * @param string $routes the statements after the imports; the three routes of the project
 *                       when empty
 */
function invoiceRoutes(string $routes = ''): string
{
    $routes = $routes === '' ? <<<'PHP'
        Route::get('/invoices', [InvoiceController::class, 'index']);
        Route::post('/invoices', [InvoiceController::class, 'store'])->middleware('auth');
        Route::get('/up', fn () => 'ok');
        PHP : $routes;

    return "<?php\n\nuse App\\Http\\Controllers\\InvoiceController;\nuse Illuminate\\Support\\Facades\\Route;\n\n{$routes}\n";
}

/**
 * Commits a small project, moves files with `git mv`, writes the changes over it (null
 * deletes a file) and places them.
 *
 * @param array<string, string|null> $changes
 * @param array<string, string> $moves from => to
 * @param list<string> $actions the controller methods the routes of the project list, each as
 *                              "Class@method"
 */
function locateChanges(array $changes, array $moves = [], array $actions = []): ChangeSet
{
    $root = temporaryProject([
        'app/Invoice.php' => invoiceClass(),
        'database/migrations/2024_01_01_000000_create_invoices_table.php' => invoicesMigration(),
        'routes/web.php' => invoiceRoutes(),
        'config/app.php' => appConfig(),
        'resources/views/invoices/show.blade.php' => invoiceView(),
        'app/Legacy.php' => "<?php\n\nnamespace App;\n\nclass Legacy {}\n",
        'app/Policies.php' => "<?php\n\nnamespace App;\n\nclass InvoicePolicy {}\n\nclass LegacyPolicy {}\n",
        'app/Concerns/HasTotal.php' => totalTrait(),
        'app/Contracts/Payable.php' => payableInterface(),
        'app/Status.php' => statusEnum(),
        'README.md' => "# Invoices\n",
    ]);

    try {
        runGit($root, 'init', '-q', '-b', 'main');
        runGit($root, 'add', '.');
        runGit($root, 'commit', '-q', '-m', 'Start');

        foreach ($moves as $from => $to) {
            is_dir(dirname("{$root}/{$to}")) || mkdir(dirname("{$root}/{$to}"), 0o755, true);
            runGit($root, 'mv', $from, $to);
        }

        foreach ($changes as $path => $content) {
            $content === null ? unlink("{$root}/{$path}") : writeFiles($root, [$path => $content]);
        }

        $context = collectIn($root, migrationCollector());

        foreach ($actions as $action) {
            $context->graph->addNode(new Node(NodeId::action(...explode('@', $action, 2)), NodeKind::Action, $action));
        }

        $files = new GitChangeSource(new Git(new BoundedCommand(timeoutSeconds: 30.0)), new UnifiedDiff())->changes($context->project, 'main');

        return services()->changeLocator()->locate($context->project, $files, $context->classes, $context->graph);
    } finally {
        removeDirectory($root);
    }
}

/**
 * @return list<string> each config change as "key at file:line"
 */
function describeConfigChanges(ChangeSet $changes): array
{
    return array_map(static fn(ConfigChange $change): string => "{$change->key} at {$change->location}", $changes->config);
}

/**
 * @return list<string> each view change as "view at file:line"
 */
function describeViewChanges(ChangeSet $changes): array
{
    return array_map(static fn(ViewChange $change): string => "{$change->view} at {$change->location}", $changes->views);
}

/**
 * @return list<string> each node change as "node at file:line"
 */
function describeNodeChanges(ChangeSet $changes): array
{
    return array_map(static fn(NodeChange $change): string => "{$change->node} at {$change->location}", $changes->nodes);
}

/**
 * @return list<string>
 */
function describeCodeChanges(ChangeSet $changes): array
{
    return array_map(
        static fn(CodeChange $change): string => "{$change->class}::" . ($change->method ?? '(body)') . " at {$change->location}",
        $changes->code,
    );
}

it('places a changed method and a changed body at their first changed line of code', function (): void {
    $changes = locateChanges(['app/Invoice.php' => str_replace(
        ["'integer'", 'return $this->total;'],
        ["'float'", 'return $this->total * 100;'],
        invoiceClass(),
    )]);

    expect(describeCodeChanges($changes))->toBe([
        'App\Invoice::(body) at app/Invoice.php:9',
        'App\Invoice::total at app/Invoice.php:13',
    ])->and($changes->cosmetic)->toBe([]);
});

it('leaves out a file whose comments, layout, method order or unused imports changed', function (): void {
    $changes = locateChanges(['app/Invoice.php' => <<<'PHP'
        <?php

        namespace App;

        use App\Models\Model;
        use App\Unused;

        /**
         * An invoice.
         */
        class Invoice extends Model
        {
            protected $casts = [
                'total' => 'integer', // stored in cents
            ];

            public function lines() { return $this->hasMany(Line::class); }

            /**
             * @return int the total in cents
             */
            public function total(): int
            {
                return $this->total;
            }
        }

        PHP]);

    expect($changes->code)->toBe([])
        ->and($changes->cosmetic)->toBe(['app/Invoice.php']);
});

it('counts a removed method, and an import that changes the parent, as a change to the body', function (string $after, string $change): void {
    expect(describeCodeChanges(locateChanges(['app/Invoice.php' => $after])))->toBe([$change]);
})->with([
    'a removed method' => [
        str_replace("\n    public function lines()\n    {\n        return \$this->hasMany(Line::class);\n    }\n", '', invoiceClass()),
        'App\Invoice::(body) at app/Invoice.php:15',
    ],
    'an import that changes the parent' => [
        str_replace('use App\Models\Model;', 'use Illuminate\Database\Eloquent\Model;', invoiceClass()),
        'App\Invoice::(body) at app/Invoice.php:7',
    ],
    'code outside the class' => [
        str_replace("<?php\n", "<?php\n\ndeclare(strict_types=1);\n", invoiceClass()),
        'App\Invoice::(body) at app/Invoice.php:3',
    ],
]);

it('counts a new method, and every part of a new class', function (): void {
    $changes = locateChanges([
        'app/Invoice.php' => str_replace("    }\n}\n", "    }\n\n    /**\n     * Whether it is paid.\n     */\n    public function paid(): bool\n    {\n        return true;\n    }\n}\n", invoiceClass()),
        'app/Payment.php' => "<?php\n\nnamespace App;\n\nclass Payment\n{\n    public function amount(): int\n    {\n        return 0;\n    }\n}\n",
    ]);

    expect(describeCodeChanges($changes))->toBe([
        'App\Invoice::paid at app/Invoice.php:24',
        'App\Payment::(body) at app/Payment.php:5',
        'App\Payment::amount at app/Payment.php:7',
    ]);
});

it('places a migration on its node, and keeps the files it cannot place', function (): void {
    $changes = locateChanges([
        'database/migrations/2024_01_01_000000_create_invoices_table.php' => invoicesMigration("\$table->id();\n            \$table->integer('total');"),
        'routes/web.php' => "<?php\n\nRoute::get('/bills', [InvoiceController::class, 'index']);\n",
        'app/Legacy.php' => null,
        'README.md' => "# Bills\n",
    ]);

    expect(array_map(static fn(NodeChange $change): string => "{$change->node} at {$change->location}", $changes->nodes))
        ->toBe(['migration:2024_01_01_000000_create_invoices_table at database/migrations/2024_01_01_000000_create_invoices_table.php:13'])
        ->and($changes->code)->toBe([])
        ->and($changes->unplaced)->toBe(['README.md', 'app/Legacy.php', 'routes/web.php']);
});

it('leaves out a migration whose comments changed', function (): void {
    $changes = locateChanges([
        'database/migrations/2024_01_01_000000_create_invoices_table.php' => invoicesMigration("// The key.\n            \$table->id();"),
    ]);

    expect($changes->nodes)->toBe([])
        ->and($changes->cosmetic)->toBe(['database/migrations/2024_01_01_000000_create_invoices_table.php']);
});

it('counts a moved file as changed, and lists where it was as not traced', function (): void {
    $changes = locateChanges(['app/Archive/Legacy.php' => "<?php\n\nnamespace App;\n\n// Kept for old links.\nclass Legacy {}\n"], [
        'database/migrations/2024_01_01_000000_create_invoices_table.php' => 'database/migrations/2025_01_01_000000_create_invoices_table.php',
        'app/Legacy.php' => 'app/Archive/Legacy.php',
        'routes/web.php' => 'routes/invoices.php',
    ]);

    expect(array_map(static fn(NodeChange $change): string => "{$change->node} at {$change->location}", $changes->nodes))
        ->toBe(['migration:2025_01_01_000000_create_invoices_table at database/migrations/2025_01_01_000000_create_invoices_table.php:1'])
        ->and(describeCodeChanges($changes))->toBe(['App\Legacy::(body) at app/Archive/Legacy.php:5'])
        ->and($changes->unplaced)->toBe([
            'app/Legacy.php',
            'database/migrations/2024_01_01_000000_create_invoices_table.php',
            'routes/invoices.php',
            'routes/web.php',
        ])
        ->and($changes->cosmetic)->toBe([]);
});

it('counts a file git compares as binary as changed in every class', function (): void {
    $changes = locateChanges([
        '.gitattributes' => "app/Invoice.php -diff\n",
        'app/Invoice.php' => str_replace("'integer'", "'float'", invoiceClass()),
    ]);

    expect(describeCodeChanges($changes))->toBe(['App\Invoice::(body) at app/Invoice.php:7'])
        ->and($changes->unplaced)->toBe(['.gitattributes'])
        ->and($changes->cosmetic)->toBe([]);
});

it('lists a file as not traced when a class left it, as with a deleted file', function (): void {
    $changes = locateChanges(['app/Policies.php' => "<?php\n\nnamespace App;\n\nclass InvoicePolicy {}\n"]);

    expect($changes->unplaced)->toBe(['app/Policies.php'])
        ->and($changes->cosmetic)->toBe([])
        ->and($changes->code)->toBe([]);
});

it('counts a changed constructor as a change to the body, which every object of the class runs', function (): void {
    $changes = locateChanges(['app/Invoice.php' => str_replace(
        "    public function total(): int\n",
        "    public function __construct(array \$attributes = [])\n    {\n        parent::__construct(\$attributes);\n        \$this->currency = 'EUR';\n    }\n\n    public function total(): int\n",
        invoiceClass(),
    )]);

    expect(describeCodeChanges($changes))->toBe(['App\Invoice::(body) at app/Invoice.php:11']);
});

it('places changes in traits, interfaces and enums, and a method without a body in the body', function (): void {
    $changes = locateChanges([
        'app/Concerns/HasTotal.php' => str_replace(['return $this->cents;', 'currency(): string'], ['return $this->cents * 100;', 'currency(): ?string'], totalTrait()),
        'app/Contracts/Payable.php' => str_replace('pay(): void', 'pay(int $cents): void', payableInterface()),
        'app/Status.php' => str_replace(['ucfirst($this->value)', "case Open = 'open';\n\n    case Paid = 'paid';"], ['strtoupper($this->value)', "case Paid = 'paid';\n\n    case Open = 'open';"], statusEnum()),
    ]);

    expect(describeCodeChanges($changes))->toBe([
        'App\Concerns\HasTotal::(body) at app/Concerns/HasTotal.php:14',
        'App\Concerns\HasTotal::total at app/Concerns/HasTotal.php:11',
        'App\Contracts\Payable::(body) at app/Contracts/Payable.php:9',
        'App\Status::(body) at app/Status.php:7',
        'App\Status::label at app/Status.php:13',
    ])->and($changes->unplaced)->toBe([])
        ->and($changes->cosmetic)->toBe([]);
});

it('leaves out an enum whose comments changed, and lists a file an enum left as not traced', function (): void {
    expect(locateChanges(['app/Status.php' => str_replace('enum Status: string', "enum Status: string\n// The status of an invoice.", statusEnum())])->cosmetic)->toBe(['app/Status.php'])
        ->and(locateChanges(['app/Status.php' => "<?php\n\nnamespace App;\n"])->unplaced)->toBe(['app/Status.php']);
});

it('places a changed route file on the actions whose routes changed', function (string $routes, array $expected): void {
    $controller = 'App\Http\Controllers\InvoiceController';
    $changes = locateChanges(['routes/web.php' => invoiceRoutes($routes)], actions: ["{$controller}@index", "{$controller}@store", "{$controller}@show"]);

    expect(describeNodeChanges($changes))->toBe($expected)
        ->and($changes->unplaced)->toBe([])
        ->and($changes->cosmetic)->toBe([]);
})->with([
    'a new uri' => [
        "Route::get('/bills', [InvoiceController::class, 'index']);\nRoute::post('/invoices', [InvoiceController::class, 'store'])->middleware('auth');\nRoute::get('/up', fn () => 'ok');",
        ['action:App\Http\Controllers\InvoiceController@index at routes/web.php:6'],
    ],
    'new middleware, through a group' => [
        "Route::get('/invoices', [InvoiceController::class, 'index']);\nRoute::middleware('verified')->group(function () {\n    Route::post('/invoices', [InvoiceController::class, 'store'])->middleware('auth');\n});\nRoute::get('/up', fn () => 'ok');",
        ['action:App\Http\Controllers\InvoiceController@store at routes/web.php:8'],
    ],
    'a removed route, at the line that took its place' => [
        "Route::get('/invoices', [InvoiceController::class, 'index']);\nRoute::get('/up', fn () => 'ok');",
        ['action:App\Http\Controllers\InvoiceController@store at routes/web.php:7'],
    ],
    'a new route, and a second route to an action' => [
        "Route::get('/invoices', [InvoiceController::class, 'index']);\nRoute::get('/bills', [InvoiceController::class, 'index']);\nRoute::post('/invoices', [InvoiceController::class, 'store'])->middleware('auth');\nRoute::get('/invoices/{invoice}', [InvoiceController::class, 'show']);\nRoute::get('/up', fn () => 'ok');",
        [
            'action:App\Http\Controllers\InvoiceController@index at routes/web.php:7',
            'action:App\Http\Controllers\InvoiceController@show at routes/web.php:9',
        ],
    ],
]);

it('keeps a route file unplaced when it changes what Nexus does not follow', function (string $routes): void {
    $controller = 'App\Http\Controllers\InvoiceController';
    $changes = locateChanges(['routes/web.php' => invoiceRoutes($routes)], actions: ["{$controller}@index", "{$controller}@store"]);

    expect($changes->nodes)->toBe([])
        ->and($changes->unplaced)->toBe(['routes/web.php']);
})->with([
    'a closure route' => ["Route::get('/invoices', [InvoiceController::class, 'index']);\nRoute::post('/invoices', [InvoiceController::class, 'store'])->middleware('auth');\nRoute::get('/up', fn () => 'up');"],
    'routes in another order' => ["Route::post('/invoices', [InvoiceController::class, 'store'])->middleware('auth');\nRoute::get('/invoices', [InvoiceController::class, 'index']);\nRoute::get('/up', fn () => 'ok');"],
    'a route to a method the routes of the project do not list' => ["Route::get('/invoices', [InvoiceController::class, 'index']);\nRoute::post('/invoices', [InvoiceController::class, 'store'])->middleware('auth');\nRoute::get('/up', fn () => 'ok');\nRoute::get('/export', [InvoiceController::class, 'export']);"],
    'a file the routes do not parse' => ["Route::get('/invoices', [InvoiceController::class, 'index'])\nRoute::get('/up', fn () => 'ok');"],
]);

it('leaves out a route file whose routes stay the same, written another way', function (): void {
    $routes = str_replace(
        ['use App\Http\Controllers\InvoiceController;', '[InvoiceController::class, '],
        ['use App\Http\Controllers\InvoiceController as Invoices;', '[Invoices::class, '],
        invoiceRoutes(),
    );
    $changes = locateChanges(['routes/web.php' => $routes], actions: ['App\Http\Controllers\InvoiceController@index', 'App\Http\Controllers\InvoiceController@store']);

    expect($changes->nodes)->toBe([])
        ->and($changes->unplaced)->toBe([])
        ->and($changes->cosmetic)->toBe(['routes/web.php']);
});

it('keeps a file outside the routes directory unplaced, whatever it registers', function (): void {
    $changes = locateChanges(['bootstrap/routes.php' => invoiceRoutes()], actions: ['App\Http\Controllers\InvoiceController@index', 'App\Http\Controllers\InvoiceController@store']);

    expect($changes->nodes)->toBe([])
        ->and($changes->unplaced)->toBe(['bootstrap/routes.php']);
});

it('places a changed config file on the values that changed', function (array $files, array $expected): void {
    $changes = locateChanges($files);

    expect(describeConfigChanges($changes))->toBe($expected)
        ->and($changes->unplaced)->toBe([])
        ->and($changes->cosmetic)->toBe([]);
})->with([
    'a value' => [['config/app.php' => appConfig("'timezone' => 'Asia/Yerevan',")], ['app.timezone at config/app.php:5']],
    'a value inside another, and a new one' => [
        ['config/app.php' => appConfig(mail: "'from' => 'invoices@example.com',\n        'reply_to' => null,\n        'bcc' => 'archive@example.com',")],
        ['app.mail.bcc at config/app.php:9', 'app.mail.from at config/app.php:7'],
    ],
    'a removed value, at the line that took its place' => [['config/app.php' => appConfig(mail: "'from' => 'billing@example.com',")], ['app.mail.reply_to at config/app.php:8']],
    'code besides the values, as the whole file' => [
        ['config/app.php' => str_replace("return [\n", "\$zone = 'UTC';\n\nreturn [\n", appConfig("'timezone' => \$zone,"))],
        ['app at config/app.php:3'],
    ],
    'a new config file' => [
        ['config/billing/invoices.php' => "<?php\n\nreturn [\n    'prefix' => 'INV',\n    'due_days' => 14,\n];\n"],
        ['billing.invoices.due_days at config/billing/invoices.php:5', 'billing.invoices.prefix at config/billing/invoices.php:4'],
    ],
]);

it('leaves out a config file whose values stay the same, and keeps a deleted one unplaced', function (): void {
    $same = locateChanges(['config/app.php' => str_replace("<?php\n", "<?php\n\nuse Illuminate\\Support\\Env;\n", appConfig())]);
    $deleted = locateChanges(['config/app.php' => null]);

    expect($same->config)->toBe([])
        ->and($same->cosmetic)->toBe(['config/app.php'])
        ->and($deleted->config)->toBe([])
        ->and($deleted->unplaced)->toBe(['config/app.php']);
});

it('places a changed view file on its view, unless it shows the same', function (array $files, array $views, array $cosmetic): void {
    $changes = locateChanges($files);

    expect(describeViewChanges($changes))->toBe($views)
        ->and($changes->cosmetic)->toBe($cosmetic)
        ->and($changes->unplaced)->toBe([]);
})->with([
    'what it shows' => [['resources/views/invoices/show.blade.php' => invoiceView('<h1>Invoice {{ $invoice->number }}</h1>')], ['invoices.show at resources/views/invoices/show.blade.php:4'], []],
    'a new view and a package view the project overrides' => [
        ['resources/views/invoices/index.blade.php' => "<ul></ul>\n", 'resources/views/vendor/pagination/simple.blade.php' => "<nav></nav>\n"],
        ['invoices.index at resources/views/invoices/index.blade.php:1', 'pagination::simple at resources/views/vendor/pagination/simple.blade.php:1'],
        [],
    ],
    'its comments alone' => [['resources/views/invoices/show.blade.php' => "{{-- The invoice page --}}\n" . invoiceView()], [], ['resources/views/invoices/show.blade.php']],
    'how its whitespace is laid out' => [['resources/views/invoices/show.blade.php' => str_replace('    ', "\t\t", invoiceView())], [], ['resources/views/invoices/show.blade.php']],
]);

it('keeps a deleted view and a file beside the views unplaced', function (): void {
    $changes = locateChanges(['resources/views/invoices/show.blade.php' => null, 'resources/views/invoices/logo.svg' => "<svg></svg>\n"]);

    expect($changes->views)->toBe([])
        ->and($changes->unplaced)->toBe(['resources/views/invoices/logo.svg', 'resources/views/invoices/show.blade.php']);
});

it('lists a file as not traced where a change may alter what the project registers with Laravel', function (): void {
    $changes = locateChanges([
        'app/Providers/AppServiceProvider.php' => classFile('App\Providers', "class AppServiceProvider extends \\Illuminate\\Support\\ServiceProvider\n{\n    use RegistersLedger;\n}"),
        'app/Providers/RegistersLedger.php' => classFile('App\Providers', "trait RegistersLedger\n{\n    public function register(): void\n    {\n        \$this->app->bind('ledger', \\App\\Ledger::class);\n    }\n}"),
        'app/Support/LedgerFacade.php' => classFile('App\Support', "class LedgerFacade extends \\Illuminate\\Support\\Facades\\Facade\n{\n    protected static function getFacadeAccessor(): string\n    {\n        return 'ledger';\n    }\n}"),
        'app/Support/Ledger.php' => classFile('App\Support', "class Ledger extends \\Illuminate\\Support\\Facades\\Facade\n{\n    public static function balance() {}\n}"),
        'app/Listeners/InvoiceSubscriber.php' => classFile('App\Listeners', "class InvoiceSubscriber\n{\n    public function subscribe(\\Illuminate\\Events\\Dispatcher \$events): array\n    {\n        return [];\n    }\n}"),
        'app/Contracts/Gateway.php' => classFile('App\Contracts', "#[\\Illuminate\\Container\\Attributes\\Bind(\\App\\StripeGateway::class)]\ninterface Gateway {}"),
        'app/Newsletter.php' => classFile('App', "class Newsletter\n{\n    public function subscribe(string \$email) {}\n}"),
    ]);

    expect($changes->unplaced)->toBe([
        'app/Contracts/Gateway.php',
        'app/Listeners/InvoiceSubscriber.php',
        'app/Providers/AppServiceProvider.php',
        'app/Providers/RegistersLedger.php',
        'app/Support/LedgerFacade.php',
    ])->and(describeCodeChanges($changes))->toContain('App\Providers\RegistersLedger::register at app/Providers/RegistersLedger.php:7');
});
