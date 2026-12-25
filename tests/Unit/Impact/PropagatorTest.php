<?php

declare(strict_types=1);

use Nexus\Graph\NodeId;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\Affected;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\CodeChange;
use Nexus\Impact\ConfigChange;
use Nexus\Impact\NodeChange;
use Nexus\Impact\ViewChange;

/**
 * @return list<string>
 */
function impactInBlog(ChangeSet $changes): array
{
    $context = collectInto('blog', migrationCollector(), modelCollector(), routeCollector(), actionCollector());

    return array_map(
        static fn(Affected $affected): string => "{$affected->node->id} ({$affected->confidence->value}) from {$affected->evidence}: " . implode(' > ', $affected->path),
        services()->propagator()->propagate($changes, $context->graph, $context->classes, projectFacts($context->graph, $context->classes, $context->project)),
    );
}

/**
 * @param string|null $method the changed method; null for a change in the class body
 */
function codeChange(string $class, ?string $method, string $location): CodeChange
{
    [$file, $line] = explode(':', $location);
    $location = new SourceLocation($file, (int) $line);

    return $method === null ? CodeChange::inBody($class, $location) : CodeChange::inMethod($class, $method, $location);
}

/**
 * @param list<string> $affected
 *
 * @return list<string> each node with its confidence, without the path
 */
function affectedNodes(array $affected): array
{
    return array_map(static fn(string $line): string => explode(' from ', $line)[0], $affected);
}

it('traces a changed repository method through the action that calls it to its route', function (): void {
    expect(impactInBlog(new ChangeSet([codeChange('App\Repositories\EloquentTagRepository', 'forPost', 'app/Repositories/EloquentTagRepository.php:14')])))->toBe([
        'route:GET /posts/{post} (inferred) from app/Repositories/EloquentTagRepository.php:14: '
            . 'code:App\Repositories\EloquentTagRepository::forPost > action:App\Http\Controllers\PostController@show > route:GET /posts/{post}',
        'action:App\Http\Controllers\PostController@show (inferred) from app/Repositories/EloquentTagRepository.php:14: '
            . 'code:App\Repositories\EloquentTagRepository::forPost > action:App\Http\Controllers\PostController@show',
    ]);
});

it('is certain about the actions whose own method changed, inherited ones included', function (): void {
    expect(affectedNodes(impactInBlog(new ChangeSet([codeChange('App\Http\Controllers\PostController', 'index', 'app/Http/Controllers/PostController.php:19')]))))->toBe([
        'route:GET /archived-posts (certain)',
        'route:GET /posts (certain)',
        'route:GET admin.blog.test/posts (certain)',
        'action:App\Http\Controllers\ArchivedPostController@index (certain)',
        'action:App\Http\Controllers\PostController@index (certain)',
    ]);
});

it('traces a changed model to every action that uses it, as inferred', function (): void {
    expect(affectedNodes(impactInBlog(new ChangeSet([codeChange('App\Models\Post', null, 'app/Models/Post.php:12')]))))->toBe([
        'route:GET /archived-posts (inferred)',
        'route:GET /posts (inferred)',
        'route:GET /posts/{post} (inferred)',
        'route:GET admin.blog.test/posts (inferred)',
        'route:POST /posts (inferred)',
        'action:App\Http\Controllers\ArchivedPostController@index (inferred)',
        'action:App\Http\Controllers\PostController@index (inferred)',
        'action:App\Http\Controllers\PostController@show (inferred)',
        'action:App\Http\Controllers\PostController@store (inferred)',
        'model:App\Models\Post (certain)',
    ]);
});

it('traces a change in the body of a parent model to the models that inherit it', function (): void {
    expect(affectedNodes(impactInBlog(new ChangeSet([codeChange('App\Models\BaseModel', null, 'app/Models/BaseModel.php:9')]))))->toBe([
        'route:GET /posts/{post} (inferred)',
        'action:App\Http\Controllers\PostController@show (inferred)',
        'model:App\Models\Comment (inferred)',
    ]);
});

it('traces a changed migration through its table and the model of that table', function (): void {
    $impact = impactInBlog(new ChangeSet(nodes: [new NodeChange(
        NodeId::migration('2024_01_10_000000_create_posts_table'),
        new SourceLocation('database/migrations/2024_01_10_000000_create_posts_table.php', 13),
    )]));

    expect(affectedNodes($impact))->toBe([
        'route:GET /archived-posts (inferred)',
        'route:GET /posts (inferred)',
        'route:GET /posts/{post} (inferred)',
        'route:GET admin.blog.test/posts (inferred)',
        'route:POST /posts (inferred)',
        'action:App\Http\Controllers\ArchivedPostController@index (inferred)',
        'action:App\Http\Controllers\PostController@index (inferred)',
        'action:App\Http\Controllers\PostController@show (inferred)',
        'action:App\Http\Controllers\PostController@store (inferred)',
        'model:App\Models\Post (inferred)',
        'table:posts (certain)',
        'migration:2024_01_10_000000_create_posts_table (certain)',
    ])->and($impact[2])->toBe(
        'route:GET /posts/{post} (inferred) from database/migrations/2024_01_10_000000_create_posts_table.php:13: '
            . 'migration:2024_01_10_000000_create_posts_table > table:posts > model:App\Models\Post > action:App\Http\Controllers\PostController@show > route:GET /posts/{post}',
    );
});

it('follows a changed route to the routes of its action, sure of both', function (): void {
    expect(impactInBlog(new ChangeSet(nodes: [new NodeChange(NodeId::action('App\Http\Controllers\PostController', 'show'), new SourceLocation('routes/web.php', 7))])))->toBe([
        'route:GET /posts/{post} (certain) from routes/web.php:7: action:App\Http\Controllers\PostController@show > route:GET /posts/{post}',
        'action:App\Http\Controllers\PostController@show (certain) from routes/web.php:7: action:App\Http\Controllers\PostController@show',
    ]);
});

it('affects nothing when nothing in the graph changed', function (): void {
    expect(impactInBlog(new ChangeSet(unplaced: ['README.md'])))->toBe([]);
});

/**
 * @return list<string> the affected nodes and their confidence, in a small invoicing project
 */
function impactInInvoices(ChangeSet $changes): array
{
    $routes = json_encode([
        ['domain' => null, 'method' => 'POST', 'uri' => 'invoices', 'name' => null, 'action' => 'App\Http\Controllers\InvoiceController@store', 'middleware' => ['web']],
        ['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'invoices/{invoice}/pdf', 'name' => null, 'action' => 'App\Http\Controllers\InvoiceController@pdf', 'middleware' => ['web']],
        ['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'admins', 'name' => null, 'action' => 'App\Http\Controllers\AdminController@index', 'middleware' => ['web']],
    ], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/Controllers/InvoiceController.php' => <<<'PHP'
            <?php

            namespace App\Http\Controllers;

            use App\Http\Requests\StoreInvoiceRequest;
            use App\Models\Invoice;
            use App\Support\InvoicePdf;
            use App\Support\InvoiceStatus;
            use Illuminate\Routing\Controllers\HasMiddleware;
            use Illuminate\Routing\Controllers\Middleware;

            class InvoiceController implements HasMiddleware
            {
                public static function middleware(): array
                {
                    return [new Middleware('auth')];
                }

                public function store(StoreInvoiceRequest $request)
                {
                    return Invoice::query()->create($request->validated());
                }

                public function pdf(Invoice $invoice)
                {
                    abort_unless($invoice->status === InvoiceStatus::PAID, 404);

                    return response(new InvoicePdf($invoice));
                }
            }
            PHP,
        'app/Http/Controllers/AdminController.php' => <<<'PHP'
            <?php

            namespace App\Http\Controllers;

            use App\Models\Admin;

            class AdminController
            {
                public function index()
                {
                    return Admin::query()->get();
                }
            }
            PHP,
        'app/Http/Requests/StoreInvoiceRequest.php' => <<<'PHP'
            <?php

            namespace App\Http\Requests;

            use Illuminate\Foundation\Http\FormRequest;

            class StoreInvoiceRequest extends FormRequest
            {
                public function rules(): array
                {
                    return ['total' => ['required', 'integer']];
                }
            }
            PHP,
        'app/Support/InvoicePdf.php' => classFile('App\Support', "final class InvoicePdf\n{\n    public function __construct(public readonly object \$invoice) {}\n}"),
        'app/Support/InvoiceStatus.php' => classFile('App\Support', "final class InvoiceStatus\n{\n    public const string PAID = 'paid';\n}"),
        'app/Models/BaseModel.php' => <<<'PHP'
            <?php

            namespace App\Models;

            use Illuminate\Database\Eloquent\Model;

            abstract class BaseModel extends Model
            {
                protected function casts(): array
                {
                    return ['created_at' => 'immutable_datetime'];
                }
            }
            PHP,
        'app/Models/Invoice.php' => classFile('App\Models', "class Invoice extends BaseModel\n{\n}"),
        'app/Models/User.php' => <<<'PHP'
            <?php

            namespace App\Models;

            use Illuminate\Foundation\Auth\User as Authenticatable;

            class User extends Authenticatable
            {
                public function isAdmin(): bool
                {
                    return false;
                }

                protected function casts(): array
                {
                    return ['password' => 'hashed'];
                }
            }
            PHP,
        'app/Models/Admin.php' => <<<'PHP'
            <?php

            namespace App\Models;

            class Admin extends User
            {
                public function isAdmin(): bool
                {
                    return true;
                }
            }
            PHP,
    ]);

    try {
        $context = collectIn($root, modelCollector(), routeCollector(), actionCollector());

        return array_map(
            static fn(Affected $affected): string => "{$affected->node->id} ({$affected->confidence->value})",
            services()->propagator()->propagate($changes, $context->graph, $context->classes, projectFacts($context->graph, $context->classes, $context->project)),
        );
    } finally {
        removeDirectory($root);
    }
}

it('traces a change in a form request to the actions that take it, since Laravel runs it first', function (): void {
    expect(impactInInvoices(new ChangeSet([codeChange('App\Http\Requests\StoreInvoiceRequest', 'rules', 'app/Http/Requests/StoreInvoiceRequest.php:9')])))->toBe([
        'route:POST /invoices (inferred)',
        'action:App\Http\Controllers\InvoiceController@store (inferred)',
    ]);
});

it('traces a change in the middleware of a controller to each of its actions', function (): void {
    expect(impactInInvoices(new ChangeSet([codeChange('App\Http\Controllers\InvoiceController', 'middleware', 'app/Http/Controllers/InvoiceController.php:14')])))->toBe([
        'route:GET /invoices/{invoice}/pdf (inferred)',
        'route:POST /invoices (inferred)',
        'action:App\Http\Controllers\InvoiceController@pdf (inferred)',
        'action:App\Http\Controllers\InvoiceController@store (inferred)',
    ]);
});

it('traces a change in the body of a class an action names, such as a constant or a constructor', function (string $class): void {
    expect(impactInInvoices(new ChangeSet([codeChange($class, null, 'app/Support/InvoiceStatus.php:7')])))->toBe([
        'route:GET /invoices/{invoice}/pdf (inferred)',
        'action:App\Http\Controllers\InvoiceController@pdf (inferred)',
    ]);
})->with(['App\Support\InvoiceStatus', 'App\Support\InvoicePdf']);

it('traces a changed method of a parent model to the models that inherit it and do not override it', function (): void {
    expect(impactInInvoices(new ChangeSet([codeChange('App\Models\BaseModel', 'casts', 'app/Models/BaseModel.php:9')])))->toBe([
        'route:GET /invoices/{invoice}/pdf (inferred)',
        'route:POST /invoices (inferred)',
        'action:App\Http\Controllers\InvoiceController@pdf (inferred)',
        'action:App\Http\Controllers\InvoiceController@store (inferred)',
        'model:App\Models\Invoice (inferred)',
    ])->and(impactInInvoices(new ChangeSet([codeChange('App\Models\User', 'casts', 'app/Models/User.php:14')])))->toContain(
        'model:App\Models\Admin (inferred)',
        'model:App\Models\User (certain)',
    )->and(impactInInvoices(new ChangeSet([codeChange('App\Models\User', 'isAdmin', 'app/Models/User.php:9')])))->not->toContain(
        'model:App\Models\Admin (inferred)',
    );
});

it('follows a changed trait method of a model only where PHP runs it, as an insteadof or an as decides', function (string $trait, string $method, array $expected): void {
    $root = temporaryProject([
        'app/Models/Post.php' => <<<'PHP'
            <?php

            namespace App\Models;

            use Illuminate\Database\Eloquent\Model;

            class Post extends Model
            {
                use Concerns\Legacy, Concerns\Modern {
                    Concerns\Modern::label insteadof Concerns\Legacy;
                }
                use Concerns\Titles {
                    title as baseTitle;
                }

                public function title() {}
            }
            PHP,
        'app/Models/Concerns/Legacy.php' => classFile('App\Models\Concerns', "trait Legacy\n{\n    public function label() {}\n}"),
        'app/Models/Concerns/Modern.php' => classFile('App\Models\Concerns', "trait Modern\n{\n    public function label() {}\n}"),
        'app/Models/Concerns/Titles.php' => classFile('App\Models\Concerns', "trait Titles\n{\n    public function title() {}\n}"),
    ]);

    try {
        $context = collectIn($root, modelCollector());
        $affected = services()->propagator()->propagate(new ChangeSet([codeChange($trait, $method, 'app/Models/Concerns/Trait.php:7')]), $context->graph, $context->classes, projectFacts($context->graph, $context->classes, $context->project));

        expect(array_map(static fn(Affected $affected): string => "{$affected->node->id} ({$affected->confidence->value})", $affected))->toBe($expected);
    } finally {
        removeDirectory($root);
    }
})->with([
    'the method an insteadof picks' => ['App\Models\Concerns\Modern', 'label', ['model:App\Models\Post (inferred)']],
    'the method an insteadof leaves out' => ['App\Models\Concerns\Legacy', 'label', []],
    'a method the model overrides, which it runs under the name an as gives' => ['App\Models\Concerns\Titles', 'title', ['model:App\Models\Post (inferred)']],
]);

/**
 * @return list<string> the affected nodes and their confidence, in a small shop whose
 *                      controller and model use traits, which pays through an interface and
 *                      keeps the status of an order in an enum
 */
function impactInOrders(ChangeSet $changes): array
{
    $routes = json_encode([
        ['domain' => null, 'method' => 'POST', 'uri' => 'orders', 'name' => null, 'action' => 'App\Http\Controllers\OrderController@store', 'middleware' => ['web']],
        ['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'orders/{order}', 'name' => null, 'action' => 'App\Http\Controllers\OrderController@show', 'middleware' => ['web']],
        ['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'statuses', 'name' => null, 'action' => 'App\Http\Controllers\StatusController@index', 'middleware' => ['web']],
    ], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/Controllers/OrderController.php' => <<<'PHP'
            <?php

            namespace App\Http\Controllers;

            use App\Billing\Gateway;
            use App\Enums\OrderStatus;
            use App\Models\Order;

            class OrderController
            {
                use Concerns\RespondsWithJson;

                public function store(Gateway $gateway)
                {
                    $gateway->charge();

                    return $this->json(Order::query()->create());
                }

                public function show(Order $order)
                {
                    return $order->status === OrderStatus::Paid ? 'paid' : 'open';
                }
            }
            PHP,
        'app/Http/Controllers/Concerns/RespondsWithJson.php' => <<<'PHP'
            <?php

            namespace App\Http\Controllers\Concerns;

            trait RespondsWithJson
            {
                protected int $code = 200;

                protected function json(mixed $data)
                {
                    return response()->json($data, $this->code);
                }
            }
            PHP,
        'app/Http/Controllers/StatusController.php' => <<<'PHP'
            <?php

            namespace App\Http\Controllers;

            use App\Enums\OrderStatus;

            class StatusController
            {
                public function index()
                {
                    return OrderStatus::Open->label();
                }
            }
            PHP,
        'app/Billing/Gateway.php' => classFile('App\Billing', "interface Gateway\n{\n    public const string CURRENCY = 'EUR';\n\n    public function charge(): void;\n}"),
        'app/Billing/StripeGateway.php' => classFile('App\Billing', "final class StripeGateway implements Gateway\n{\n    public function charge(): void {}\n}"),
        'app/Enums/OrderStatus.php' => <<<'PHP'
            <?php

            namespace App\Enums;

            enum OrderStatus: string
            {
                case Open = 'open';
                case Paid = 'paid';

                public function label(): string
                {
                    return ucfirst($this->value);
                }
            }
            PHP,
        'app/Models/Order.php' => <<<'PHP'
            <?php

            namespace App\Models;

            use App\Casts\Money;
            use App\Enums\OrderStatus;
            use Illuminate\Database\Eloquent\Model;

            class Order extends Model
            {
                use Concerns\HasReference;

                protected $casts = ['status' => OrderStatus::class, 'total' => Money::class . ':EUR'];
            }
            PHP,
        'app/Casts/Money.php' => <<<'PHP'
            <?php

            namespace App\Casts;

            use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

            final class Money implements CastsAttributes
            {
                public function get($model, string $key, mixed $value, array $attributes): int
                {
                    return (int) $value;
                }

                public function set($model, string $key, mixed $value, array $attributes): int
                {
                    return (int) $value;
                }
            }
            PHP,
        'app/Models/Concerns/HasReference.php' => <<<'PHP'
            <?php

            namespace App\Models\Concerns;

            trait HasReference
            {
                protected $guarded = [];

                public static function bootHasReference(): void
                {
                    static::creating(static fn($order) => $order->reference = uniqid());
                }
            }
            PHP,
    ]);

    try {
        $context = collectIn($root, modelCollector(), routeCollector(), actionCollector());

        return array_map(
            static fn(Affected $affected): string => "{$affected->node->id} ({$affected->confidence->value})",
            services()->propagator()->propagate($changes, $context->graph, $context->classes, projectFacts($context->graph, $context->classes, $context->project)),
        );
    } finally {
        removeDirectory($root);
    }
}

it('traces a changed trait method to the actions that run it', function (): void {
    expect(impactInOrders(new ChangeSet([codeChange('App\Http\Controllers\Concerns\RespondsWithJson', 'json', 'app/Http/Controllers/Concerns/RespondsWithJson.php:11')])))->toBe([
        'route:POST /orders (certain)',
        'action:App\Http\Controllers\OrderController@store (certain)',
    ]);
});

it('traces a change in the body of a trait to every action of the classes that use it', function (): void {
    expect(impactInOrders(new ChangeSet([codeChange('App\Http\Controllers\Concerns\RespondsWithJson', null, 'app/Http/Controllers/Concerns/RespondsWithJson.php:7')])))->toBe([
        'route:GET /orders/{order} (inferred)',
        'route:POST /orders (inferred)',
        'action:App\Http\Controllers\OrderController@show (inferred)',
        'action:App\Http\Controllers\OrderController@store (inferred)',
    ]);
});

it('traces a change in a trait of a model to the model and the actions that use it', function (?string $method, int $line): void {
    expect(impactInOrders(new ChangeSet([codeChange('App\Models\Concerns\HasReference', $method, "app/Models/Concerns/HasReference.php:{$line}")])))->toBe([
        'route:GET /orders/{order} (inferred)',
        'route:POST /orders (inferred)',
        'action:App\Http\Controllers\OrderController@show (inferred)',
        'action:App\Http\Controllers\OrderController@store (inferred)',
        'model:App\Models\Order (inferred)',
    ]);
})->with([
    'a property' => [null, 7],
    'a boot method Eloquent runs' => ['bootHasReference', 11],
]);

it('traces a change in an interface to the actions that name it or run its implementations', function (): void {
    expect(impactInOrders(new ChangeSet([codeChange('App\Billing\Gateway', null, 'app/Billing/Gateway.php:7')])))->toBe([
        'route:POST /orders (inferred)',
        'action:App\Http\Controllers\OrderController@store (inferred)',
    ]);
});

it('traces a change in an enum to the actions that name it and the models that cast to it', function (?string $method, int $line): void {
    expect(impactInOrders(new ChangeSet([codeChange('App\Enums\OrderStatus', $method, "app/Enums/OrderStatus.php:{$line}")])))->toBe([
        'route:GET /orders/{order} (inferred)',
        'route:GET /statuses (inferred)',
        'route:POST /orders (inferred)',
        'action:App\Http\Controllers\OrderController@show (inferred)',
        'action:App\Http\Controllers\OrderController@store (inferred)',
        'action:App\Http\Controllers\StatusController@index (inferred)',
        'model:App\Models\Order (inferred)',
    ]);
})->with([
    'a case' => [null, 8],
    'a method an action runs' => ['label', 12],
]);

it('traces a change in a cast class to the models that cast to it', function (): void {
    expect(impactInOrders(new ChangeSet([codeChange('App\Casts\Money', 'get', 'app/Casts/Money.php:11')])))->toBe([
        'route:GET /orders/{order} (inferred)',
        'route:POST /orders (inferred)',
        'action:App\Http\Controllers\OrderController@show (inferred)',
        'action:App\Http\Controllers\OrderController@store (inferred)',
        'model:App\Models\Order (inferred)',
    ]);
});

/**
 * @return list<string> what the changes reach in an application whose action dispatches a job
 *                      and fires an event, each with its confidence, evidence and path
 */
function impactInQueuedWork(ChangeSet $changes): array
{
    $routes = json_encode([['domain' => null, 'method' => 'POST', 'uri' => 'payments', 'name' => null, 'action' => 'App\Http\Controllers\PaymentController@store', 'middleware' => ['web']]], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'bootstrap/app.php' => "<?php\n\nreturn Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))->create();\n",
        'app/Http/Controllers/PaymentController.php' => classFile('App\Http\Controllers', "class PaymentController\n{\n    public function store()\n    {\n        \\App\\Jobs\\SettlePayment::dispatch();\n        event(new \\App\\Events\\PaymentReceived());\n    }\n}"),
        'app/Jobs/SettlePayment.php' => classFile('App\Jobs', "class SettlePayment implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    use \\Illuminate\\Foundation\\Queue\\Queueable;\n\n    public function handle(\\App\\Services\\Ledger \$ledger)\n    {\n        \$ledger->record(config('payments.currency'));\n    }\n\n    public function backoff(): array\n    {\n        return [1, 5];\n    }\n\n    public function failed()\n    {\n        \\App\\Models\\Receipt::query();\n    }\n}"),
        'app/Jobs/ExpireHolds.php' => classFile('App\Jobs', "class ExpireHolds implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle(\\App\\Services\\Ledger \$ledger)\n    {\n        \$ledger->record();\n    }\n}"),
        'app/Events/PaymentReceived.php' => classFile('App\Events', 'class PaymentReceived {}'),
        'app/Listeners/SendReceipt.php' => classFile('App\Listeners', "class SendReceipt\n{\n    public function handle(\\App\\Events\\PaymentReceived \$event)\n    {\n        \\App\\Models\\Receipt::query();\n\n        return view('receipts.sent');\n    }\n}"),
        'app/Services/Ledger.php' => classFile('App\Services', "class Ledger\n{\n    public function record() {}\n}"),
        'app/Models/Receipt.php' => classFile('App\Models', 'class Receipt extends \Illuminate\Database\Eloquent\Model {}'),
    ]);

    try {
        $context = collectIn($root, modelCollector(), routeCollector(), actionCollector(), services()->jobCollector(), services()->listenerCollector());

        return array_map(
            static fn(Affected $affected): string => "{$affected->node->id} ({$affected->confidence->value}) from {$affected->evidence}: " . implode(' > ', $affected->path),
            services()->propagator()->propagate($changes, $context->graph, $context->classes, projectFacts($context->graph, $context->classes, $context->project)),
        );
    } finally {
        removeDirectory($root);
    }
}

it('traces a change in what a job runs to the job, and to the actions that dispatch it', function (): void {
    expect(impactInQueuedWork(new ChangeSet([codeChange('App\Services\Ledger', 'record', 'app/Services/Ledger.php:7')])))->toBe([
        'route:POST /payments (inferred) from app/Services/Ledger.php:7: code:App\Services\Ledger::record > action:App\Http\Controllers\PaymentController@store > route:POST /payments',
        'action:App\Http\Controllers\PaymentController@store (inferred) from app/Services/Ledger.php:7: code:App\Services\Ledger::record > action:App\Http\Controllers\PaymentController@store',
        'job:App\Jobs\ExpireHolds (inferred) from app/Services/Ledger.php:7: code:App\Services\Ledger::record > job:App\Jobs\ExpireHolds',
        'job:App\Jobs\SettlePayment (inferred) from app/Services/Ledger.php:7: code:App\Services\Ledger::record > job:App\Jobs\SettlePayment',
    ]);
});

it('is certain about a job or a listener whose own method changed', function (): void {
    expect(affectedNodes(impactInQueuedWork(new ChangeSet([
        codeChange('App\Jobs\SettlePayment', 'handle', 'app/Jobs/SettlePayment.php:9'),
        codeChange('App\Listeners\SendReceipt', 'handle', 'app/Listeners/SendReceipt.php:7'),
    ]))))->toBe([
        'route:POST /payments (inferred)',
        'action:App\Http\Controllers\PaymentController@store (inferred)',
        'job:App\Jobs\SettlePayment (certain)',
        'listener:App\Listeners\SendReceipt@handle (certain)',
    ]);
});

it('traces a changed model to the jobs and the listeners that use it, in failed() too', function (): void {
    expect(affectedNodes(impactInQueuedWork(new ChangeSet([codeChange('App\Models\Receipt', null, 'app/Models/Receipt.php:7')]))))->toBe([
        'route:POST /payments (inferred)',
        'action:App\Http\Controllers\PaymentController@store (inferred)',
        'job:App\Jobs\SettlePayment (inferred)',
        'listener:App\Listeners\SendReceipt@handle (inferred)',
        'model:App\Models\Receipt (certain)',
    ]);
});

it('follows a change in failed(), which the queue runs when a job fails, to the job', function (): void {
    expect(affectedNodes(impactInQueuedWork(new ChangeSet([codeChange('App\Jobs\SettlePayment', 'failed', 'app/Jobs/SettlePayment.php:21')]))))->toBe([
        'route:POST /payments (inferred)',
        'action:App\Http\Controllers\PaymentController@store (inferred)',
        'job:App\Jobs\SettlePayment (certain)',
    ]);
});

it('follows a change in a method the queue asks a job, such as backoff(), to the job', function (): void {
    expect(affectedNodes(impactInQueuedWork(new ChangeSet([codeChange('App\Jobs\SettlePayment', 'backoff', 'app/Jobs/SettlePayment.php:16')]))))->toBe([
        'route:POST /payments (inferred)',
        'action:App\Http\Controllers\PaymentController@store (inferred)',
        'job:App\Jobs\SettlePayment (certain)',
    ]);
});

it('traces a changed config value and a changed view to the job and the listener that read and render them', function (): void {
    $changes = new ChangeSet(
        config: [new ConfigChange('payments.currency', new SourceLocation('config/payments.php', 5))],
        views: [new ViewChange('receipts.sent', new SourceLocation('resources/views/receipts/sent.blade.php', 1))],
    );

    expect(affectedNodes(impactInQueuedWork($changes)))->toBe([
        'route:POST /payments (inferred)',
        'action:App\Http\Controllers\PaymentController@store (inferred)',
        'job:App\Jobs\SettlePayment (certain)',
        'listener:App\Listeners\SendReceipt@handle (certain)',
    ]);
});

/**
 * @return list<string> what the changes reach in an application whose action sends a JSON
 *                      resource of receipts, each with its confidence
 */
function impactInApi(ChangeSet $changes): array
{
    $routes = json_encode([['domain' => null, 'method' => 'GET|HEAD', 'uri' => 'api/receipts', 'name' => null, 'action' => 'App\Http\Controllers\ReceiptController@index', 'middleware' => ['api']]], JSON_THROW_ON_ERROR);
    $root = temporaryProject([
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/Controllers/ReceiptController.php' => classFile('App\Http\Controllers', "class ReceiptController\n{\n    public function index()\n    {\n        return \\App\\Http\\Resources\\ReceiptResource::collection(\\App\\Models\\Receipt::all());\n    }\n}"),
        'app/Http/Resources/ReceiptResource.php' => classFile('App\Http\Resources', "class ReceiptResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public static \$wrap = 'receipts';\n\n    public function toArray(\$request): array\n    {\n        return ['total' => \\App\\Services\\Money::format(\$this->total, config('payments.currency'))];\n    }\n}"),
        'app/Services/Money.php' => classFile('App\Services', "class Money\n{\n    public static function format(int \$cents, string \$currency): string\n    {\n        return \$cents . \$currency;\n    }\n}"),
        'app/Models/Receipt.php' => classFile('App\Models', 'class Receipt extends \Illuminate\Database\Eloquent\Model {}'),
    ]);

    try {
        $context = collectIn($root, modelCollector(), routeCollector(), actionCollector(), services()->resourceCollector());

        return affectedNodes(array_map(
            static fn(Affected $affected): string => "{$affected->node->id} ({$affected->confidence->value}) from {$affected->evidence}",
            services()->propagator()->propagate($changes, $context->graph, $context->classes, projectFacts($context->graph, $context->classes, $context->project)),
        ));
    } finally {
        removeDirectory($root);
    }
}

it('traces a change in a resource, in what it runs or in the config it reads to the resource and the actions that send it', function (ChangeSet $changes, string $resource): void {
    expect(impactInApi($changes))->toBe([
        'route:GET /api/receipts (inferred)',
        'action:App\Http\Controllers\ReceiptController@index (inferred)',
        "resource:App\\Http\\Resources\\ReceiptResource ({$resource})",
    ]);
})->with([
    'its own toArray()' => [new ChangeSet([codeChange('App\Http\Resources\ReceiptResource', 'toArray', 'app/Http/Resources/ReceiptResource.php:9')]), 'certain'],
    'its body, such as $wrap' => [new ChangeSet([codeChange('App\Http\Resources\ReceiptResource', null, 'app/Http/Resources/ReceiptResource.php:7')]), 'inferred'],
    'a method toArray() calls' => [new ChangeSet([codeChange('App\Services\Money', 'format', 'app/Services/Money.php:7')]), 'inferred'],
    'a config value toArray() reads' => [new ChangeSet(config: [new ConfigChange('payments.currency', new SourceLocation('config/payments.php', 5))]), 'certain'],
]);

it('traces a changed model to the resources that wrap it, as inferred', function (): void {
    expect(impactInApi(new ChangeSet([codeChange('App\Models\Receipt', null, 'app/Models/Receipt.php:5')])))->toBe([
        'route:GET /api/receipts (inferred)',
        'action:App\Http\Controllers\ReceiptController@index (inferred)',
        'model:App\Models\Receipt (certain)',
        'resource:App\Http\Resources\ReceiptResource (inferred)',
    ]);
});
