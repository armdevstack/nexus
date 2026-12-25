<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\FrameworkCall;
use Nexus\Php\ReachedMethod;

/**
 * @param array<string, string> $classes path under app/ => code after the namespace line
 *
 * @return list<string>
 */
function reach(array $classes, string $class, string $method, int $maxHops): array
{
    $files = [];

    foreach ($classes as $path => $code) {
        $namespace = trim('App\\' . str_replace('/', '\\', dirname($path)), '\\.');
        $files["app/{$path}"] = "<?php\n\nnamespace {$namespace};\n\n{$code}\n";
    }

    $root = temporaryProject($files);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $graph = callGraph($project, $classes);

        return array_map(
            static fn(ReachedMethod $reached): string => "{$reached->method->owner->name}::{$reached->method->name}" . ($reached->method->closure === null ? '' : " closure at line {$reached->method->closure}") . " on {$reached->class} ({$reached->hops})",
            $graph->reach($class, $method, $maxHops),
        );
    } finally {
        removeDirectory($root);
    }
}

const SAME_OBJECT = [
    'Base.php' => <<<'PHP'
        abstract class Base
        {
            public function handle()
            {
                return $this->step() . self::own() . static::late();
            }

            protected function step()
            {
                return 'base';
            }

            private static function own()
            {
                return static::late();
            }

            public static function late()
            {
                return 'base';
            }
        }
        PHP,
    'Child.php' => <<<'PHP'
        final class Child extends Base
        {
            protected function step()
            {
                return parent::step() . $this->step() . $this->other->step();
            }

            public static function late()
            {
                return 'child';
            }
        }
        PHP,
];

const OTHER_OBJECTS = [
    'Http/OrderController.php' => <<<'PHP'
        use App\Billing\Audit;
        use App\Billing\Gateway;
        use App\Billing\Invoices;
        use App\Billing\Ledger;
        use App\Billing\Totals;

        final class OrderController
        {
            private Ledger $ledger;

            public function __construct(private Invoices $invoices) {}

            public function store(Gateway $gateway, $unknown)
            {
                $this->invoices->issue();
                $this->ledger->record();
                $gateway->charge();
                $totals = new Totals();
                $totals->sum();
                Audit::log();
                $this->invoices->repository->save();
                $unknown->vanish();
            }
        }
        PHP,
    'Billing/Invoices.php' => <<<'PHP'
        final class Invoices
        {
            public function __construct(public InvoiceRepository $repository) {}

            public function issue()
            {
                $this->repository->save();
            }
        }
        PHP,
    'Billing/InvoiceRepository.php' => 'final class InvoiceRepository { public function save() {} }',
    'Billing/Ledger.php' => 'final class Ledger { public function record() { (new Archive())->store(); } }',
    'Billing/Archive.php' => 'final class Archive { public function store() { Deep::dive(); } }',
    'Billing/Deep.php' => 'final class Deep { public static function dive() {} }',
    'Billing/Gateway.php' => 'interface Gateway { public function charge(); }',
    'Billing/StripeGateway.php' => 'final class StripeGateway implements Gateway { public function charge() {} }',
    'Billing/AbstractGateway.php' => 'abstract class AbstractGateway implements Gateway { public function charge() {} }',
    'Billing/PaypalGateway.php' => 'final class PaypalGateway extends AbstractGateway {}',
    'Billing/Totals.php' => 'final class Totals { public function sum() {} }',
    'Billing/Audit.php' => 'final class Audit { public static function log() { self::log(); } }',
];

const NAMED_CLASS = [
    'Document.php' => <<<'PHP'
        abstract class Document
        {
            public static function stamp()
            {
                return static::label();
            }

            public static function label()
            {
                return 'document';
            }

            public function title()
            {
                return $this->label();
            }
        }
        PHP,
    'Invoice.php' => <<<'PHP'
        final class Invoice extends Document
        {
            public function total()
            {
                return Invoice::sum() . Document::stamp() . Document::title() . Ledger::sum();
            }

            public static function sum()
            {
                return 0;
            }

            public static function label()
            {
                return 'invoice';
            }

            public function title()
            {
                return 'own';
            }
        }
        PHP,
    'Ledger.php' => 'final class Ledger { public static function sum() {} }',
];

const ABSTRACT_TYPES = [
    'Http/ReportController.php' => <<<'PHP'
        use App\Reports\Exporter;
        use App\Reports\Draft;

        final class ReportController
        {
            public function __construct(private Exporter $exporter) {}

            public function show(Draft $draft)
            {
                $this->exporter->export();
                $draft->render();
            }
        }
        PHP,
    'Reports/Exporter.php' => 'abstract class Exporter { abstract public function export(); }',
    'Reports/CsvExporter.php' => 'final class CsvExporter extends Exporter { public function export() {} }',
    'Reports/PdfExporter.php' => 'class PdfExporter extends Exporter { public function export() {} }',
    'Reports/SignedPdfExporter.php' => 'final class SignedPdfExporter extends PdfExporter {}',
    'Reports/BaseExporter.php' => 'abstract class BaseExporter extends Exporter {}',
    'Reports/Draft.php' => 'abstract class Draft { public function render() {} }',
];

it('follows calls on the same object to the methods PHP would run, each once', function (): void {
    expect(reach(SAME_OBJECT, 'App\Child', 'handle', 0))->toBe([
        'App\Base::handle on App\Child (0)',
        'App\Child::step on App\Child (0)',
        'App\Base::own on App\Child (0)',
        'App\Child::late on App\Child (0)',
        'App\Base::step on App\Child (0)',
    ]);
});

it('follows calls on objects whose class the code states, with the fewest hops', function (): void {
    expect(reach(OTHER_OBJECTS, 'App\Http\OrderController', 'store', 2))->toBe([
        'App\Http\OrderController::store on App\Http\OrderController (0)',
        'App\Billing\Invoices::issue on App\Billing\Invoices (1)',
        'App\Billing\Ledger::record on App\Billing\Ledger (1)',
        'App\Billing\AbstractGateway::charge on App\Billing\PaypalGateway (1)',
        'App\Billing\StripeGateway::charge on App\Billing\StripeGateway (1)',
        'App\Billing\Totals::sum on App\Billing\Totals (1)',
        'App\Billing\Audit::log on App\Billing\Audit (1)',
        'App\Billing\InvoiceRepository::save on App\Billing\InvoiceRepository (1)',
        'App\Billing\Archive::store on App\Billing\Archive (2)',
    ]);
});

it('stops at the hop limit and reaches nothing from a method the project does not declare', function (): void {
    expect(reach(OTHER_OBJECTS, 'App\Http\OrderController', 'store', 0))
        ->toBe(['App\Http\OrderController::store on App\Http\OrderController (0)'])
        ->and(reach(OTHER_OBJECTS, 'App\Http\OrderController', 'missing', 2))->toBe([]);
});

it('takes a call that names the class or a parent as one on the same object', function (): void {
    expect(reach(NAMED_CLASS, 'App\Invoice', 'total', 0))->toBe([
        'App\Invoice::total on App\Invoice (0)',
        'App\Invoice::sum on App\Invoice (0)',
        'App\Document::stamp on App\Document (0)',
        'App\Document::title on App\Invoice (0)',
        'App\Document::label on App\Document (0)',
        'App\Invoice::label on App\Invoice (0)',
    ]);
});

it('follows a call through an abstract type to the concrete classes that extend it', function (): void {
    expect(reach(ABSTRACT_TYPES, 'App\Http\ReportController', 'show', 1))->toBe([
        'App\Http\ReportController::show on App\Http\ReportController (0)',
        'App\Reports\CsvExporter::export on App\Reports\CsvExporter (1)',
        'App\Reports\PdfExporter::export on App\Reports\PdfExporter (1)',
        'App\Reports\PdfExporter::export on App\Reports\SignedPdfExporter (1)',
        'App\Reports\Draft::render on App\Reports\Draft (1)',
    ]);
});

const TRAITS = [
    'Http/InvoiceController.php' => <<<'PHP'
        class InvoiceController extends BaseController
        {
            use Concerns\Exports;

            public function show()
            {
                $this->export();
                $this->label();
                $this->stamp();
            }

            public function label() {}
        }
        PHP,
    'Http/Concerns/Exports.php' => <<<'PHP'
        trait Exports
        {
            use Formats;

            public function export()
            {
                self::format();
                parent::boot();
            }

            public function label() {}

            abstract public function stamp();
        }
        PHP,
    'Http/Concerns/Formats.php' => 'trait Formats { public function format() {} }',
    'Http/BaseController.php' => 'abstract class BaseController { public function boot() {} public function stamp() {} }',
    'Labels/Sheet.php' => <<<'PHP'
        class Sheet
        {
            use Editor {
                config as baseConfig;
            }
            use Legacy, Modern {
                Modern::render insteadof Legacy;
                Legacy::render as legacyRender;
            }

            public function config()
            {
                return $this->baseConfig() . $this->render() . $this->legacyRender();
            }
        }
        PHP,
    'Labels/Editor.php' => 'trait Editor { public function config() {} }',
    'Labels/Legacy.php' => 'trait Legacy { public function render() {} }',
    'Labels/Modern.php' => 'trait Modern { public function render() {} }',
];

it('runs the methods of the traits a class uses, as PHP composes them', function (): void {
    expect(reach(TRAITS, 'App\Http\InvoiceController', 'show', 0))->toBe([
        'App\Http\InvoiceController::show on App\Http\InvoiceController (0)',
        'App\Http\Concerns\Exports::export on App\Http\InvoiceController (0)',
        'App\Http\InvoiceController::label on App\Http\InvoiceController (0)',
        'App\Http\BaseController::stamp on App\Http\InvoiceController (0)',
        'App\Http\Concerns\Formats::format on App\Http\InvoiceController (0)',
        'App\Http\BaseController::boot on App\Http\InvoiceController (0)',
    ]);
});

it('runs the trait method an insteadof picks or an alias names', function (): void {
    expect(reach(TRAITS, 'App\Labels\Sheet', 'config', 0))->toBe([
        'App\Labels\Sheet::config on App\Labels\Sheet (0)',
        'App\Labels\Editor::config on App\Labels\Sheet (0)',
        'App\Labels\Modern::render on App\Labels\Sheet (0)',
        'App\Labels\Legacy::render on App\Labels\Sheet (0)',
    ]);
});

const NESTED_TRAITS = [
    'Picked/Base.php' => 'class Base { public function x() {} public function legacy() {} }',
    'Picked/Inner.php' => 'trait Inner { public function x() {} }',
    'Picked/Outer.php' => 'trait Outer { use Inner; }',
    'Picked/Other.php' => 'trait Other { public function x() {} }',
    'Picked/Renders.php' => 'trait Renders { public function render() {} }',
    'Picked/Page.php' => <<<'PHP'
        class Page extends Base
        {
            use Outer, Other {
                Outer::x insteadof Other;
            }
            use Renders {
                render as legacy;
            }

            public function show()
            {
                $this->x();
                $this->legacy();
                parent::legacy();
            }
        }
        PHP,
    'Own/Source.php' => 'trait Source { public function y() {} }',
    'Own/Named.php' => 'trait Named { use Source { y as x; } public function x() {} }',
    'Own/Card.php' => 'class Card { use Named; public function show() { $this->x(); } }',
];

it('composes each trait from its own body and the traits it uses, as PHP does', function (string $class, array $expected): void {
    expect(reach(NESTED_TRAITS, $class, 'show', 0))->toBe($expected);
})->with([
    'an insteadof picks a trait whose method comes from a trait it uses, an alias hides a parent method' => ['App\Picked\Page', [
        'App\Picked\Page::show on App\Picked\Page (0)',
        'App\Picked\Inner::x on App\Picked\Page (0)',
        'App\Picked\Renders::render on App\Picked\Page (0)',
        'App\Picked\Base::legacy on App\Picked\Page (0)',
    ]],
    "a trait's own method wins over an alias its traits give" => ['App\Own\Card', [
        'App\Own\Card::show on App\Own\Card (0)',
        'App\Own\Named::x on App\Own\Card (0)',
    ]],
]);

it('starts self and parent in a trait method at the level PHP found the method at', function (): void {
    $classes = [
        'Levels/Stamps.php' => 'trait Stamps { public function stamp() { parent::seal(); self::sign(); } }',
        'Levels/Base.php' => 'class Base { public function seal() {} public function sign() {} }',
        'Levels/Draft.php' => 'class Draft extends Base { use Stamps; public function seal() {} public function sign() {} }',
        'Levels/Contract.php' => 'class Contract extends Draft { use Stamps; public function stamp() { parent::stamp(); } public function sign() {} }',
    ];

    expect(reach($classes, 'App\Levels\Contract', 'stamp', 0))->toBe([
        'App\Levels\Contract::stamp on App\Levels\Contract (0)',
        'App\Levels\Stamps::stamp on App\Levels\Contract (0)',
        'App\Levels\Base::seal on App\Levels\Contract (0)',
        'App\Levels\Draft::sign on App\Levels\Contract (0)',
    ]);
});

const ENUMS = [
    'Enums/Status.php' => <<<'PHP'
        enum Status: string
        {
            use Colors;

            case Draft = 'draft';

            public function label()
            {
                return self::Draft->color();
            }

            public static function fallback() {}
        }
        PHP,
    'Enums/Colors.php' => 'trait Colors { public function color() {} }',
    'Http/StatusController.php' => <<<'PHP'
        class StatusController
        {
            public function show(\App\Enums\Status $status)
            {
                $status->label();
                \App\Enums\Status::fallback();
                \App\Enums\Status::Draft->color();
                Holder::CURRENT->label();
            }
        }
        PHP,
    'Http/Holder.php' => 'class Holder { const CURRENT = \App\Enums\Status::Draft; public function label() {} }',
    'Contracts/HasColor.php' => 'interface HasColor { public function color(); }',
    'Enums/Tone.php' => "enum Tone implements \\App\\Contracts\\HasColor\n{\n    case Warm;\n\n    public function color() {}\n}",
    'Http/PaletteController.php' => 'class PaletteController { public function show(\App\Contracts\HasColor $color) { $color->color(); } }',
];

it('runs the methods of an enum through a typed variable, a static call and a case', function (): void {
    expect(reach(ENUMS, 'App\Http\StatusController', 'show', 1))->toBe([
        'App\Http\StatusController::show on App\Http\StatusController (0)',
        'App\Enums\Status::label on App\Enums\Status (1)',
        'App\Enums\Status::fallback on App\Enums\Status (1)',
        'App\Enums\Colors::color on App\Enums\Status (1)',
    ]);
});

it('runs the methods of an enum through an interface it implements', function (): void {
    expect(reach(ENUMS, 'App\Http\PaletteController', 'show', 1))->toBe([
        'App\Http\PaletteController::show on App\Http\PaletteController (0)',
        'App\Enums\Tone::color on App\Enums\Tone (1)',
    ]);
});

it('follows calls on objects the code asks the service container for, in each way Laravel offers', function (): void {
    $service = static fn(string $class, string $method): string => "class {$class}\n{\n    public function {$method}() {}\n}";
    $classes = [
        'Http/Controllers/InvoiceController.php' => <<<'PHP'
            use App\Services\Audit;
            use App\Services\Billing;
            use App\Services\Invoices;
            use App\Services\Mailer;
            use App\Services\Reports;
            use Illuminate\Container\Container;
            use Illuminate\Support\Facades\App;

            class InvoiceController
            {
                public function store(string $name)
                {
                    app(Billing::class)->charge();
                    resolve(Invoices::class)->issue();
                    $reports = App::make(Reports::class);
                    $reports->send();
                    $audit = app()->makeWith(Audit::class, ['level' => 'high']);
                    $audit->log();
                    Container::getInstance()->get(Mailer::class)->deliver();
                    app($name)->unknown();
                    app()->unknown();
                }
            }
            PHP,
        'Providers/InvoiceProvider.php' => <<<'PHP'
            use App\Services\Billing;

            class InvoiceProvider
            {
                public function boot()
                {
                    $this->app->make(Billing::class)->charge();
                }
            }
            PHP,
        'Services/Audit.php' => $service('Audit', 'log'),
        'Services/Billing.php' => $service('Billing', 'charge'),
        'Services/Invoices.php' => $service('Invoices', 'issue'),
        'Services/Mailer.php' => $service('Mailer', 'deliver'),
        'Services/Reports.php' => $service('Reports', 'send'),
    ];

    expect(reach($classes, 'App\Http\Controllers\InvoiceController', 'store', 1))->toBe([
        'App\Http\Controllers\InvoiceController::store on App\Http\Controllers\InvoiceController (0)',
        'App\Services\Billing::charge on App\Services\Billing (1)',
        'App\Services\Invoices::issue on App\Services\Invoices (1)',
        'App\Services\Reports::send on App\Services\Reports (1)',
        'App\Services\Audit::log on App\Services\Audit (1)',
        'App\Services\Mailer::deliver on App\Services\Mailer (1)',
    ])->and(reach($classes, 'App\Providers\InvoiceProvider', 'boot', 1))->toBe([
        'App\Providers\InvoiceProvider::boot on App\Providers\InvoiceProvider (0)',
        'App\Services\Billing::charge on App\Services\Billing (1)',
    ]);
});

it('follows a facade, a real-time facade and a name the container binds to the classes it builds, and a static method the facade declares to the facade', function (): void {
    $service = static fn(string $class, string $method, string $implements = ''): string => "class {$class}{$implements}\n{\n    public function {$method}() {}\n}";
    $classes = [
        'Http/Controllers/PaymentController.php' => <<<'PHP'
            use App\Facades\Billing;
            use Facades\App\Services\Ledger;

            class PaymentController
            {
                public function store()
                {
                    Billing::charge();
                    Ledger::record();
                    app('reports')->send();
                    $gateway = resolve('gateway');
                    $gateway->pay();
                    Billing::fake();
                }
            }
            PHP,
        'Facades/Billing.php' => <<<'PHP'
            use Illuminate\Support\Facades\Facade;

            class Billing extends Facade
            {
                protected static function getFacadeAccessor()
                {
                    return 'billing';
                }

                public static function fake()
                {
                    static::swap(new \App\Services\FakeBilling());
                }
            }
            PHP,
        'Providers/AppServiceProvider.php' => <<<'PHP'
            use App\Contracts\Gateway;
            use App\Services\Billing;
            use App\Services\Reports;
            use Illuminate\Support\ServiceProvider;

            class AppServiceProvider extends ServiceProvider
            {
                public $bindings = ['gateway' => Gateway::class];

                public function register()
                {
                    $this->app->singleton('billing', fn () => new Billing());
                    $this->app->bind('reports', Reports::class);
                }
            }
            PHP,
        'Contracts/Gateway.php' => "interface Gateway\n{\n    public function pay();\n}",
        'Services/Billing.php' => "class Billing\n{\n    public function charge() {}\n\n    public function fake() {}\n}",
        'Services/Ledger.php' => $service('Ledger', 'record'),
        'Services/Reports.php' => $service('Reports', 'send'),
        'Services/StripeGateway.php' => $service('StripeGateway', 'pay', ' implements \App\Contracts\Gateway'),
    ];

    expect(reach($classes, 'App\Http\Controllers\PaymentController', 'store', 1))->toBe([
        'App\Http\Controllers\PaymentController::store on App\Http\Controllers\PaymentController (0)',
        'App\Services\Billing::charge on App\Services\Billing (1)',
        'App\Services\Ledger::record on App\Services\Ledger (1)',
        'App\Services\Reports::send on App\Services\Reports (1)',
        'App\Services\StripeGateway::pay on App\Services\StripeGateway (1)',
        'App\Facades\Billing::fake on App\Facades\Billing (1)',
    ]);
});

it('follows the jobs, mails and notifications the code hands Laravel to the methods it runs for them', function (): void {
    $classes = [
        'Http/Controllers/InvoiceController.php' => <<<'PHP'
            use App\Jobs\ArchiveInvoice;
            use App\Jobs\SendInvoice;
            use App\Mail\InvoiceMail;
            use App\Notifications\InvoiceDue;
            use Illuminate\Support\Facades\Mail;

            class InvoiceController
            {
                public function store($user)
                {
                    SendInvoice::dispatch();
                    $archive = new ArchiveInvoice();
                    dispatch($archive);
                    Mail::to($user)->send(new InvoiceMail());
                    $user->notify(new InvoiceDue());
                }
            }
            PHP,
        'Jobs/SendInvoice.php' => "class SendInvoice\n{\n    public function handle(\\App\\Services\\Ledger \$ledger)\n    {\n        \$ledger->record();\n    }\n}",
        'Jobs/ArchiveInvoice.php' => "class ArchiveInvoice\n{\n    public function __invoke() {}\n\n    public function failed() {}\n}",
        'Mail/InvoiceMail.php' => "class InvoiceMail extends \\Illuminate\\Mail\\Mailable\n{\n    public function content() {}\n}",
        'Notifications/InvoiceDue.php' => "class InvoiceDue extends \\Illuminate\\Notifications\\Notification\n{\n    public function via(\$notifiable) {}\n\n    public function toMail(\$notifiable) {}\n}",
        'Services/Ledger.php' => "class Ledger\n{\n    public function record() {}\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\InvoiceController', 'store', 2))->toBe([
        'App\Http\Controllers\InvoiceController::store on App\Http\Controllers\InvoiceController (0)',
        'App\Jobs\SendInvoice::handle on App\Jobs\SendInvoice (1)',
        'App\Jobs\ArchiveInvoice::__invoke on App\Jobs\ArchiveInvoice (1)',
        'App\Jobs\ArchiveInvoice::failed on App\Jobs\ArchiveInvoice (1)',
        'App\Mail\InvoiceMail::content on App\Mail\InvoiceMail (1)',
        'App\Notifications\InvoiceDue::via on App\Notifications\InvoiceDue (1)',
        'App\Notifications\InvoiceDue::toMail on App\Notifications\InvoiceDue (1)',
        'App\Services\Ledger::record on App\Services\Ledger (2)',
    ]);
});

it('follows the JSON resources the code creates to the methods Laravel runs as it sends them, resources nested in a resource included', function (): void {
    $classes = [
        'Http/Controllers/PostController.php' => <<<'PHP'
            use App\Http\Resources\CommentCollection;
            use App\Http\Resources\PostResource;
            use App\Http\Resources\TagResource;

            class PostController
            {
                public function index($posts)
                {
                    return PostResource::collection($posts);
                }

                public function show($post)
                {
                    return ['post' => PostResource::make($post), 'tags' => TagResource::collection($post->tags), 'comments' => new CommentCollection($post->comments)];
                }
            }
            PHP,
        'Http/Resources/PostResource.php' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray($request)
                {
                    return ['id' => $this->id, 'author' => new AuthorResource($this->author)];
                }

                public function with($request)
                {
                    return [];
                }
            }
            PHP,
        'Http/Resources/AuthorResource.php' => "class AuthorResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public function toArray(\$request)\n    {\n        return [];\n    }\n}",
        'Http/Resources/TagResource.php' => "class TagResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public function toArray(\$request)\n    {\n        return [];\n    }\n\n    public function with(\$request)\n    {\n        return [];\n    }\n}",
        'Http/Resources/CommentCollection.php' => "class CommentCollection extends \\Illuminate\\Http\\Resources\\Json\\ResourceCollection\n{\n    public function paginationInformation(\$request, \$paginated, \$default)\n    {\n        return \$default;\n    }\n}",
        'Http/Resources/CommentResource.php' => "class CommentResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public function toArray(\$request)\n    {\n        return [];\n    }\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\PostController', 'index', 2))->toBe([
        'App\Http\Controllers\PostController::index on App\Http\Controllers\PostController (0)',
        'App\Http\Resources\PostResource::toArray on App\Http\Resources\PostResource (1)',
        'App\Http\Resources\AuthorResource::toArray on App\Http\Resources\AuthorResource (2)',
    ])->and(reach($classes, 'App\Http\Controllers\PostController', 'show', 1))->toBe([
        'App\Http\Controllers\PostController::show on App\Http\Controllers\PostController (0)',
        'App\Http\Resources\PostResource::toArray on App\Http\Resources\PostResource (1)',
        'App\Http\Resources\PostResource::with on App\Http\Resources\PostResource (1)',
        'App\Http\Resources\TagResource::toArray on App\Http\Resources\TagResource (1)',
        'App\Http\Resources\CommentCollection::paginationInformation on App\Http\Resources\CommentCollection (1)',
        'App\Http\Resources\CommentResource::toArray on App\Http\Resources\CommentResource (1)',
    ]);
});

it('follows the models the code turns into JSON resources to the resource Laravel picks for them, or the one the code names', function (): void {
    $toArray = static fn(string $class, string $base = 'JsonResource'): string => "class {$class} extends \\Illuminate\\Http\\Resources\\Json\\{$base}\n{\n    public function toArray(\$request)\n    {\n        return [];\n    }\n}";
    $classes = [
        'Http/Controllers/PostController.php' => <<<'PHP'
            use App\Http\Resources\PostSummary;
            use App\Models\Post;

            class PostController
            {
                public function index()
                {
                    return Post::latest()->get()->toResourceCollection();
                }

                public function show(Post $post)
                {
                    return $post->toResource();
                }

                public function comments(Post $post)
                {
                    return $post->comments->toResourceCollection();
                }

                public function summary(Post $post)
                {
                    return $post->toResource(PostSummary::class);
                }
            }
            PHP,
        'Models/Post.php' => "class Post extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class);\n    }\n}",
        'Models/Comment.php' => 'class Comment extends \Illuminate\Database\Eloquent\Model {}',
        'Http/Resources/PostResource.php' => $toArray('PostResource'),
        'Http/Resources/PostSummary.php' => $toArray('PostSummary'),
        'Http/Resources/CommentResource.php' => $toArray('CommentResource'),
        'Http/Resources/CommentCollection.php' => $toArray('CommentCollection', 'ResourceCollection'),
    ];
    $controller = 'App\Http\Controllers\PostController';

    expect(reach($classes, $controller, 'index', 1))->toBe([
        'App\Http\Controllers\PostController::index on App\Http\Controllers\PostController (0)',
        'App\Http\Resources\PostResource::toArray on App\Http\Resources\PostResource (1)',
    ])->and(reach($classes, $controller, 'show', 1))->toBe([
        'App\Http\Controllers\PostController::show on App\Http\Controllers\PostController (0)',
        'App\Http\Resources\PostResource::toArray on App\Http\Resources\PostResource (1)',
    ])->and(reach($classes, $controller, 'comments', 1))->toBe([
        'App\Http\Controllers\PostController::comments on App\Http\Controllers\PostController (0)',
        'App\Http\Resources\CommentCollection::toArray on App\Http\Resources\CommentCollection (1)',
        'App\Http\Resources\CommentResource::toArray on App\Http\Resources\CommentResource (1)',
    ])->and(reach($classes, $controller, 'summary', 1))->toBe([
        'App\Http\Controllers\PostController::summary on App\Http\Controllers\PostController (0)',
        'App\Http\Resources\PostSummary::toArray on App\Http\Resources\PostSummary (1)',
    ]);
});

it('follows an event the code dispatches to the listeners Laravel runs for it', function (): void {
    $classes = [
        'Http/Controllers/InvoiceController.php' => "use App\\Events\\InvoicePaid;\n\nclass InvoiceController\n{\n    public function pay()\n    {\n        event(new InvoicePaid());\n    }\n\n    public function refund()\n    {\n        InvoicePaid::dispatch();\n    }\n}",
        'Events/InvoicePaid.php' => "class InvoicePaid\n{\n    use \\Illuminate\\Foundation\\Events\\Dispatchable;\n}",
        'Listeners/SendReceipt.php' => "class SendReceipt\n{\n    public function handle(\\App\\Events\\InvoicePaid \$event)\n    {\n        new \\App\\Services\\Mailer()->receipt();\n    }\n}",
        'Providers/EventServiceProvider.php' => "class EventServiceProvider extends \\Illuminate\\Foundation\\Support\\Providers\\EventServiceProvider\n{\n    protected \$listen = [\\App\\Events\\InvoicePaid::class => [\\App\\Listeners\\SendReceipt::class]];\n}",
        'Services/Mailer.php' => "class Mailer\n{\n    public function receipt() {}\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\InvoiceController', 'pay', 2))->toBe([
        'App\Http\Controllers\InvoiceController::pay on App\Http\Controllers\InvoiceController (0)',
        'App\Listeners\SendReceipt::handle on App\Listeners\SendReceipt (1)',
        'App\Services\Mailer::receipt on App\Services\Mailer (2)',
    ])->and(reach($classes, 'App\Http\Controllers\InvoiceController', 'refund', 1))->toBe([
        'App\Http\Controllers\InvoiceController::refund on App\Http\Controllers\InvoiceController (0)',
        'App\Listeners\SendReceipt::handle on App\Listeners\SendReceipt (1)',
    ]);
});

it('follows an event whose class Laravel or a package declares to the listeners the project registers for it', function (): void {
    $classes = [
        'Http/Controllers/RegisterController.php' => "use Illuminate\\Auth\\Events\\Registered;\n\nclass RegisterController\n{\n    public function store(\\App\\Models\\User \$user)\n    {\n        event(new Registered(\$user));\n    }\n\n    public function verify(\\Illuminate\\Auth\\Events\\Verified \$event)\n    {\n        event(\$event);\n    }\n\n    public function welcome(\$user)\n    {\n        Registered::dispatch(\$user);\n    }\n}",
        'Models/User.php' => 'class User {}',
        'Listeners/CreateTeam.php' => "class CreateTeam\n{\n    public function handle(\\Illuminate\\Auth\\Events\\Registered \$event) {}\n}",
        'Listeners/AuditLogin.php' => "class AuditLogin\n{\n    public function handle(\$event) {}\n}",
        'Providers/EventServiceProvider.php' => "class EventServiceProvider extends \\Illuminate\\Foundation\\Support\\Providers\\EventServiceProvider\n{\n    protected \$listen = [\n        \\Illuminate\\Auth\\Events\\Registered::class => [\\App\\Listeners\\CreateTeam::class],\n        'Illuminate\\Auth\\Events\\*' => [\\App\\Listeners\\AuditLogin::class],\n    ];\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\RegisterController', 'store', 1))->toBe([
        'App\Http\Controllers\RegisterController::store on App\Http\Controllers\RegisterController (0)',
        'App\Listeners\CreateTeam::handle on App\Listeners\CreateTeam (1)',
        'App\Listeners\AuditLogin::handle on App\Listeners\AuditLogin (1)',
    ])->and(reach($classes, 'App\Http\Controllers\RegisterController', 'verify', 1))->toBe([
        'App\Http\Controllers\RegisterController::verify on App\Http\Controllers\RegisterController (0)',
        'App\Listeners\AuditLogin::handle on App\Listeners\AuditLogin (1)',
    ])->and(reach($classes, 'App\Http\Controllers\RegisterController', 'welcome', 1))->toBe([
        'App\Http\Controllers\RegisterController::welcome on App\Http\Controllers\RegisterController (0)',
        'App\Listeners\CreateTeam::handle on App\Listeners\CreateTeam (1)',
        'App\Listeners\AuditLogin::handle on App\Listeners\AuditLogin (1)',
    ]);
});

it('follows a model the code writes to its observers and to the listeners of the events the write fires', function (): void {
    $classes = [
        'Http/Controllers/PostController.php' => <<<'PHP'
            use App\Models\Post;

            class PostController
            {
                public function store()
                {
                    Post::create([]);
                }

                public function update(Post $post)
                {
                    $post->update([]);
                }

                public function hide(Post $post, \App\Services\Draft $draft)
                {
                    $post->updateQuietly([]);
                    Post::where('draft', true)->delete();
                    $post->comments()->create([]);
                    $draft->save();
                }

                public function archive(Post $post)
                {
                    $post->archive();
                }
            }
            PHP,
        'Models/Post.php' => <<<'PHP'
            use App\Events\PostDeleted;
            use App\Observers\PostObserver;
            use Illuminate\Database\Eloquent\Attributes\ObservedBy;

            #[ObservedBy(PostObserver::class)]
            class Post extends \Illuminate\Database\Eloquent\Model
            {
                protected $dispatchesEvents = ['deleted' => PostDeleted::class];

                public function archive()
                {
                    $this->delete();
                }

                public function comments()
                {
                    return $this->hasMany(Comment::class);
                }
            }
            PHP,
        'Observers/PostObserver.php' => "use App\\Models\\Post;\n\nclass PostObserver\n{\n    public function creating(Post \$post) {}\n\n    public function created(Post \$post) {}\n\n    public function updated(Post \$post) {}\n\n    public function deleted(Post \$post) {}\n}",
        'Services/Draft.php' => "class Draft\n{\n    public function __call(\$method, \$arguments) {}\n}",
        'Events/PostDeleted.php' => 'class PostDeleted {}',
        'Listeners/ForgetPost.php' => "class ForgetPost\n{\n    public function handle(\\App\\Events\\PostDeleted \$event) {}\n}",
        'Listeners/ReindexPost.php' => "class ReindexPost\n{\n    public function handle(\$post) {}\n}",
        'Listeners/AuditModels.php' => "class AuditModels\n{\n    public function handle(\$event, \$models) {}\n}",
        'Providers/EventServiceProvider.php' => <<<'PHP'
            class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
            {
                protected $listen = [
                    \App\Events\PostDeleted::class => [\App\Listeners\ForgetPost::class],
                    'eloquent.saved: App\Models\Post' => [\App\Listeners\ReindexPost::class],
                    'eloquent.*' => [\App\Listeners\AuditModels::class],
                ];
            }
            PHP,
    ];

    expect(reach($classes, 'App\Http\Controllers\PostController', 'store', 1))->toBe([
        'App\Http\Controllers\PostController::store on App\Http\Controllers\PostController (0)',
        'App\Listeners\AuditModels::handle on App\Listeners\AuditModels (1)',
        'App\Observers\PostObserver::creating on App\Observers\PostObserver (1)',
        'App\Observers\PostObserver::created on App\Observers\PostObserver (1)',
        'App\Listeners\ReindexPost::handle on App\Listeners\ReindexPost (1)',
    ])->and(reach($classes, 'App\Http\Controllers\PostController', 'update', 1))->toBe([
        'App\Http\Controllers\PostController::update on App\Http\Controllers\PostController (0)',
        'App\Listeners\AuditModels::handle on App\Listeners\AuditModels (1)',
        'App\Observers\PostObserver::updated on App\Observers\PostObserver (1)',
        'App\Listeners\ReindexPost::handle on App\Listeners\ReindexPost (1)',
    ])->and(reach($classes, 'App\Http\Controllers\PostController', 'hide', 1))->toBe([
        'App\Http\Controllers\PostController::hide on App\Http\Controllers\PostController (0)',
        'App\Models\Post::comments on App\Models\Post (1)',
    ])->and(reach($classes, 'App\Http\Controllers\PostController', 'archive', 2))->toBe([
        'App\Http\Controllers\PostController::archive on App\Http\Controllers\PostController (0)',
        'App\Models\Post::archive on App\Models\Post (1)',
        'App\Listeners\AuditModels::handle on App\Listeners\AuditModels (2)',
        'App\Listeners\ForgetPost::handle on App\Listeners\ForgetPost (2)',
        'App\Observers\PostObserver::deleted on App\Observers\PostObserver (2)',
    ]);
});

it('follows a model the code writes to the closures its boot methods register for the events the write fires, through parent::boot() too', function (): void {
    $classes = [
        'Http/Controllers/PostController.php' => <<<'PHP'
            use App\Models\Post;

            class PostController
            {
                public function store()
                {
                    Post::create([]);
                }

                public function destroy(Post $post)
                {
                    $post->delete();
                }
            }
            PHP,
        'Models/Model.php' => <<<'PHP'
            abstract class Model extends \Illuminate\Database\Eloquent\Model
            {
                protected static function boot()
                {
                    parent::boot();

                    static::creating(fn ($model) => \App\Support\Uuid::fill($model));
                }
            }
            PHP,
        'Models/Post.php' => <<<'PHP'
            class Post extends Model
            {
                use Concerns\HasSlug;

                protected static function boot()
                {
                    parent::boot();
                }

                protected static function booted()
                {
                    static::created(function (Post $post) {
                        \App\Support\Audit::record($post);
                    });
                    static::deleting(fn ($post) => $post->detachTags());
                    static::saving(...);
                }

                public function detachTags() {}
            }
            PHP,
        'Models/Concerns/HasSlug.php' => <<<'PHP'
            trait HasSlug
            {
                public static function bootHasSlug()
                {
                    static::saving(fn ($model) => $model->fillSlug());
                }

                public function fillSlug() {}
            }
            PHP,
        'Support/Uuid.php' => "class Uuid\n{\n    public static function fill(\$model) {}\n}",
        'Support/Audit.php' => "class Audit\n{\n    public static function record(\$model) {}\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\PostController', 'store', 2))->toBe([
        'App\Http\Controllers\PostController::store on App\Http\Controllers\PostController (0)',
        'App\Models\Concerns\HasSlug::bootHasSlug closure at line 9 on App\Models\Post (1)',
        'App\Models\Model::boot closure at line 11 on App\Models\Post (1)',
        'App\Models\Post::booted closure at line 16 on App\Models\Post (1)',
        'App\Models\Concerns\HasSlug::fillSlug on App\Models\Post (2)',
        'App\Support\Uuid::fill on App\Support\Uuid (2)',
        'App\Support\Audit::record on App\Support\Audit (2)',
    ])->and(reach($classes, 'App\Http\Controllers\PostController', 'destroy', 2))->toBe([
        'App\Http\Controllers\PostController::destroy on App\Http\Controllers\PostController (0)',
        'App\Models\Post::booted closure at line 19 on App\Models\Post (1)',
        'App\Models\Post::detachTags on App\Models\Post (2)',
    ]);
});

it('follows a write on a query or a relation of a model to what it fires, and a mass write of a query to nothing', function (): void {
    $classes = [
        'Http/Controllers/CommentController.php' => <<<'PHP'
            use App\Models\Comment;
            use App\Models\Post;

            class CommentController
            {
                public function store(Post $post)
                {
                    $post->comments()->create([]);
                }

                public function attach(Post $post, Comment $comment)
                {
                    $post->comments()->save($comment);
                }

                public function import()
                {
                    Comment::where('imported', false)->firstOrCreate([]);
                }

                public function purge()
                {
                    Comment::where('spam', true)->delete();
                    Comment::query()->update(['read' => true]);
                    Comment::where('spam', true)->publish();
                }
            }
            PHP,
        'Models/Post.php' => "class Post extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function comments()\n    {\n        return \$this->hasMany(Comment::class)->latest();\n    }\n}",
        'Models/Comment.php' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\ObservedBy(\\App\\Observers\\CommentObserver::class)]\nclass Comment extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function publish() {}\n}",
        'Observers/CommentObserver.php' => "class CommentObserver\n{\n    public function created() {}\n\n    public function updated() {}\n\n    public function saved() {}\n\n    public function deleted() {}\n}",
    ];
    $created = [
        'App\Observers\CommentObserver::created on App\Observers\CommentObserver (1)',
        'App\Observers\CommentObserver::saved on App\Observers\CommentObserver (1)',
    ];

    expect(reach($classes, 'App\Http\Controllers\CommentController', 'store', 1))->toBe([
        'App\Http\Controllers\CommentController::store on App\Http\Controllers\CommentController (0)',
        ...$created,
        'App\Models\Post::comments on App\Models\Post (1)',
    ])->and(reach($classes, 'App\Http\Controllers\CommentController', 'attach', 1))->toBe([
        'App\Http\Controllers\CommentController::attach on App\Http\Controllers\CommentController (0)',
        'App\Observers\CommentObserver::created on App\Observers\CommentObserver (1)',
        'App\Observers\CommentObserver::updated on App\Observers\CommentObserver (1)',
        'App\Observers\CommentObserver::saved on App\Observers\CommentObserver (1)',
        'App\Models\Post::comments on App\Models\Post (1)',
    ])->and(reach($classes, 'App\Http\Controllers\CommentController', 'import', 1))->toBe([
        'App\Http\Controllers\CommentController::import on App\Http\Controllers\CommentController (0)',
        ...$created,
    ])->and(reach($classes, 'App\Http\Controllers\CommentController', 'purge', 1))->toBe([
        'App\Http\Controllers\CommentController::purge on App\Http\Controllers\CommentController (0)',
    ]);
});

it('follows a write through a method the model declares itself to what its parent fires, when it calls it', function (): void {
    $classes = [
        'Http/Controllers/CommentController.php' => "class CommentController\n{\n    public function store(\\App\\Models\\Comment \$comment)\n    {\n        \$comment->save();\n    }\n\n    public function publish(\\App\\Models\\Comment \$comment)\n    {\n        \$comment->publish();\n    }\n}",
        'Models/Comment.php' => <<<'PHP'
            class Comment extends \Illuminate\Database\Eloquent\Model
            {
                public function save(array $options = [])
                {
                    $this->stamp();

                    return parent::save($options);
                }

                public function publish()
                {
                    static::create([]);
                }

                public function stamp() {}

                protected static function booted(): void
                {
                    static::observe(\App\Observers\CommentObserver::class);
                }
            }
            PHP,
        'Observers/CommentObserver.php' => "class CommentObserver\n{\n    public function created() {}\n\n    public function saved() {}\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\CommentController', 'store', 2))->toBe([
        'App\Http\Controllers\CommentController::store on App\Http\Controllers\CommentController (0)',
        'App\Models\Comment::save on App\Models\Comment (1)',
        'App\Models\Comment::stamp on App\Models\Comment (1)',
        'App\Observers\CommentObserver::created on App\Observers\CommentObserver (2)',
        'App\Observers\CommentObserver::saved on App\Observers\CommentObserver (2)',
    ])->and(reach($classes, 'App\Http\Controllers\CommentController', 'publish', 2))->toBe([
        'App\Http\Controllers\CommentController::publish on App\Http\Controllers\CommentController (0)',
        'App\Models\Comment::publish on App\Models\Comment (1)',
        'App\Observers\CommentObserver::created on App\Observers\CommentObserver (2)',
        'App\Observers\CommentObserver::saved on App\Observers\CommentObserver (2)',
    ]);
});

it('follows a call through a relation of a model read as a property to the very model it loads, also the first of a collection it loads, and not through a relation to a model of any class', function (): void {
    $classes = [
        'Http/Controllers/CommentController.php' => <<<'PHP'
            use App\Models\Comment;

            class CommentController
            {
                public function approve(Comment $comment)
                {
                    $comment->post->publish();
                    $comment->post?->author->notify();
                    $comment->replies->first()->publish();
                    $comment->commentable->publish();
                }
            }
            PHP,
        'Models/Comment.php' => <<<'PHP'
            class Comment extends \Illuminate\Database\Eloquent\Model
            {
                public function post()
                {
                    return $this->belongsTo(Post::class);
                }

                public function replies()
                {
                    return $this->hasMany(self::class, 'parent_id');
                }

                public function commentable()
                {
                    return $this->morphTo();
                }

                public function publish() {}
            }
            PHP,
        'Models/Post.php' => "class Post extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function author()\n    {\n        return \$this->belongsTo(User::class);\n    }\n\n    public function publish() {}\n}",
        'Models/DraftPost.php' => "class DraftPost extends Post\n{\n    public function publish() {}\n}",
        'Models/User.php' => "class User extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function notify() {}\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\CommentController', 'approve', 1))->toBe([
        'App\Http\Controllers\CommentController::approve on App\Http\Controllers\CommentController (0)',
        'App\Models\Post::publish on App\Models\Post (1)',
        'App\Models\User::notify on App\Models\User (1)',
        'App\Models\Comment::publish on App\Models\Comment (1)',
    ]);
});

it('follows a model a query finds, at once or through a variable, to its methods and to what writing it fires, and not models a query gets', function (): void {
    $classes = [
        'Http/Controllers/PostController.php' => <<<'PHP'
            class PostController
            {
                public function publish(int $id)
                {
                    $post = \App\Models\Post::where('id', $id)->firstOrFail();
                    $post->publish();
                    $post->delete();
                }

                public function bump(int $id)
                {
                    $query = \App\Models\Post::query();
                    $post = $query->find($id);
                    $post->touch();
                }

                public function archive()
                {
                    $posts = \App\Models\Post::all();
                    $posts->push(new \App\Models\Post());
                    $posts->publish();
                }

                public function remove(int $id)
                {
                    \App\Models\Post::findOrFail($id)->delete();
                    \App\Models\Post::query()->latest()->first()?->publish();
                }
            }
            PHP,
        'Models/Post.php' => "class Post extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function publish() {}\n\n    protected static function booted(): void\n    {\n        static::observe(\\App\\Observers\\PostObserver::class);\n    }\n}",
        'Observers/PostObserver.php' => "class PostObserver\n{\n    public function updated() {}\n\n    public function deleted() {}\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\PostController', 'publish', 2))->toBe([
        'App\Http\Controllers\PostController::publish on App\Http\Controllers\PostController (0)',
        'App\Models\Post::publish on App\Models\Post (1)',
        'App\Observers\PostObserver::deleted on App\Observers\PostObserver (1)',
    ])->and(reach($classes, 'App\Http\Controllers\PostController', 'bump', 2))->toBe([
        'App\Http\Controllers\PostController::bump on App\Http\Controllers\PostController (0)',
        'App\Observers\PostObserver::updated on App\Observers\PostObserver (1)',
    ])->and(reach($classes, 'App\Http\Controllers\PostController', 'archive', 2))->toBe([
        'App\Http\Controllers\PostController::archive on App\Http\Controllers\PostController (0)',
    ])->and(reach($classes, 'App\Http\Controllers\PostController', 'remove', 2))->toBe([
        'App\Http\Controllers\PostController::remove on App\Http\Controllers\PostController (0)',
        'App\Observers\PostObserver::deleted on App\Observers\PostObserver (1)',
        'App\Models\Post::publish on App\Models\Post (1)',
    ]);
});

it('follows the objects a method Laravel runs returns to what Laravel runs on them: middleware, channels and mailables', function (): void {
    $classes = [
        'Http/Controllers/InvoiceController.php' => "class InvoiceController\n{\n    public function send(\\App\\Models\\User \$user)\n    {\n        \\App\\Jobs\\SendInvoice::dispatch();\n        \$user->notify(new \\App\\Notifications\\InvoiceDue());\n    }\n}",
        'Models/User.php' => 'class User {}',
        'Jobs/SendInvoice.php' => "class SendInvoice implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle() {}\n\n    public function middleware(): array\n    {\n        \$skip = function () {\n            return new \\App\\Jobs\\Middleware\\Unused();\n        };\n\n        return [new \\App\\Jobs\\Middleware\\RateLimited(), (new \\App\\Jobs\\Middleware\\Audited())->tag('invoices')];\n    }\n}",
        'Jobs/Middleware/RateLimited.php' => "class RateLimited\n{\n    public function handle(\$job, \$next) {}\n}",
        'Jobs/Middleware/Audited.php' => "class Audited\n{\n    public function handle(\$job, \$next) {}\n\n    public function tag(string \$tag): static\n    {\n        return \$this;\n    }\n}",
        'Jobs/Middleware/Unused.php' => "class Unused\n{\n    public function handle(\$job, \$next) {}\n}",
        'Notifications/InvoiceDue.php' => "class InvoiceDue extends \\Illuminate\\Notifications\\Notification\n{\n    public function via(\$notifiable): array\n    {\n        return [\\App\\Notifications\\Channels\\SmsChannel::class, 'mail'];\n    }\n\n    public function toMail(\$notifiable)\n    {\n        return (new \\App\\Mail\\InvoiceMail())->to(\$notifiable->email);\n    }\n}",
        'Notifications/Channels/SmsChannel.php' => "class SmsChannel\n{\n    public function send(\$notifiable, \$notification) {}\n}",
        'Mail/InvoiceMail.php' => "class InvoiceMail extends \\Illuminate\\Mail\\Mailable\n{\n    public function content() {}\n}",
    ];

    expect(reach($classes, 'App\Http\Controllers\InvoiceController', 'send', 2))->toBe([
        'App\Http\Controllers\InvoiceController::send on App\Http\Controllers\InvoiceController (0)',
        'App\Jobs\SendInvoice::handle on App\Jobs\SendInvoice (1)',
        'App\Jobs\SendInvoice::middleware on App\Jobs\SendInvoice (1)',
        'App\Notifications\InvoiceDue::via on App\Notifications\InvoiceDue (1)',
        'App\Notifications\InvoiceDue::toMail on App\Notifications\InvoiceDue (1)',
        'App\Jobs\Middleware\Audited::tag on App\Jobs\Middleware\Audited (2)',
        'App\Jobs\Middleware\RateLimited::handle on App\Jobs\Middleware\RateLimited (2)',
        'App\Jobs\Middleware\Audited::handle on App\Jobs\Middleware\Audited (2)',
        'App\Notifications\Channels\SmsChannel::send on App\Notifications\Channels\SmsChannel (2)',
        'App\Mail\InvoiceMail::content on App\Mail\InvoiceMail (2)',
    ]);
});

const RETURNED_OBJECTS = [
    'Http/Controllers/PostController.php' => <<<'PHP'
        class PostController
        {
            public function __construct(private \App\Repositories\PostRepository $posts) {}

            public function show(int $id)
            {
                $this->posts->find($id)->publish();
            }

            public function latest()
            {
                $post = $this->posts->latest();
                $post?->archive();
            }

            public function report()
            {
                $this->posts->report()->forYear(2024)->withTotals()->render();
            }

            public function walk()
            {
                $post = $this->posts->first();

                while ($post !== null) {
                    $post->visit();
                    $post = $post->next();
                }
            }

            public function export()
            {
                $this->posts->exporter()->export();
                $this->posts->all()->each(fn ($post) => $post);
            }

            public function queue()
            {
                $job = $this->posts->job();
                dispatch($job);
            }
        }
        PHP,
    'Repositories/PostRepository.php' => <<<'PHP'
        use App\Models\Post;
        use Illuminate\Support\Collection;

        class PostRepository
        {
            public function find(int $id): Post
            {
                return Post::query()->findOrFail($id);
            }

            public function latest(): ?Post
            {
                return Post::query()->latest()->first();
            }

            public function first(): ?Post
            {
                return Post::query()->oldest()->first();
            }

            public function report(): \App\Reports\PostReport
            {
                return new \App\Reports\PostReport();
            }

            public function exporter(): \App\Reports\Exporter
            {
                return new \App\Reports\CsvExporter();
            }

            public function all(): Collection
            {
                return Post::all()->toBase();
            }

            public function job(): \App\Jobs\PublishPost
            {
                return new \App\Jobs\PublishPost();
            }
        }
        PHP,
    'Models/Post.php' => <<<'PHP'
        class Post extends \Illuminate\Database\Eloquent\Model
        {
            public function publish() {}

            public function archive() {}

            public function visit() {}

            public function next(): ?static
            {
                return static::query()->where('id', '>', $this->id)->first();
            }
        }
        PHP,
    'Reports/PostReport.php' => <<<'PHP'
        class PostReport
        {
            public function forYear(int $year): static
            {
                return $this;
            }

            public function withTotals(): self
            {
                return $this;
            }

            public function render() {}
        }
        PHP,
    'Reports/Exporter.php' => "abstract class Exporter\n{\n    abstract public function export();\n}",
    'Reports/CsvExporter.php' => "class CsvExporter extends Exporter\n{\n    public function export() {}\n}",
    'Reports/PdfExporter.php' => "class PdfExporter extends Exporter\n{\n    public function export() {}\n}",
    'Jobs/PublishPost.php' => "class PublishPost implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle() {}\n}",
];

it('follows calls on what a method of the project returns, as its declared return type names it', function (string $method, array $expected): void {
    expect(reach(RETURNED_OBJECTS, 'App\Http\Controllers\PostController', $method, 1))->toBe($expected);
})->with([
    'a call on what a call returns' => ['show', [
        'App\Http\Controllers\PostController::show on App\Http\Controllers\PostController (0)',
        'App\Models\Post::publish on App\Models\Post (1)',
        'App\Repositories\PostRepository::find on App\Repositories\PostRepository (1)',
    ]],
    'a variable a call fills, called through ?->' => ['latest', [
        'App\Http\Controllers\PostController::latest on App\Http\Controllers\PostController (0)',
        'App\Repositories\PostRepository::latest on App\Repositories\PostRepository (1)',
        'App\Models\Post::archive on App\Models\Post (1)',
    ]],
    'static and self as the class the method runs on' => ['report', [
        'App\Http\Controllers\PostController::report on App\Http\Controllers\PostController (0)',
        'App\Reports\PostReport::render on App\Reports\PostReport (1)',
        'App\Reports\PostReport::withTotals on App\Reports\PostReport (1)',
        'App\Reports\PostReport::forYear on App\Reports\PostReport (1)',
        'App\Repositories\PostRepository::report on App\Repositories\PostRepository (1)',
    ]],
    'a variable a call on itself fills again' => ['walk', [
        'App\Http\Controllers\PostController::walk on App\Http\Controllers\PostController (0)',
        'App\Repositories\PostRepository::first on App\Repositories\PostRepository (1)',
        'App\Models\Post::visit on App\Models\Post (1)',
        'App\Models\Post::next on App\Models\Post (1)',
    ]],
    'an abstract class, as each concrete class that extends it, and a class outside the project' => ['export', [
        'App\Http\Controllers\PostController::export on App\Http\Controllers\PostController (0)',
        'App\Reports\CsvExporter::export on App\Reports\CsvExporter (1)',
        'App\Reports\PdfExporter::export on App\Reports\PdfExporter (1)',
        'App\Repositories\PostRepository::exporter on App\Repositories\PostRepository (1)',
        'App\Repositories\PostRepository::all on App\Repositories\PostRepository (1)',
    ]],
    'a job a call returns, dispatched' => ['queue', [
        'App\Http\Controllers\PostController::queue on App\Http\Controllers\PostController (0)',
        'App\Repositories\PostRepository::job on App\Repositories\PostRepository (1)',
        'App\Jobs\PublishPost::handle on App\Jobs\PublishPost (1)',
    ]],
]);

const READ_PROPERTIES = [
    'Services/OrderService.php' => <<<'PHP'
        use App\Models\Comment;
        use App\Repositories\Repository;

        class OrderService
        {
            public ?Order $order = null;

            public function __construct(protected Repository $repository) {}

            public function own()
            {
                $repository = $this->repository;

                return $repository->findOpen();
            }

            public function ofVariable(Order $order)
            {
                $customer = $order->customer;
                $customer->notify();
            }

            public function chain()
            {
                $customer = $this->order?->customer;
                $customer?->notify();
            }

            public function again(Node $node)
            {
                $node = $node->next;
                $node->visit();
            }

            public function relation(Comment $comment)
            {
                $post = $comment->post;
                $post->publish();
            }

            public function undeclared(Order $order)
            {
                $total = $order->total;
                $total->notify();
            }
        }
        PHP,
    'Services/Order.php' => "class Order\n{\n    public Customer \$customer;\n}",
    'Services/Customer.php' => "class Customer\n{\n    public function notify() {}\n}",
    'Services/Node.php' => "class Node\n{\n    public ?Node \$next = null;\n\n    public function visit() {}\n}",
    'Repositories/Repository.php' => 'interface Repository {}',
    'Repositories/OrderRepository.php' => "class OrderRepository implements Repository\n{\n    public function findOpen() {}\n}",
    'Repositories/UserRepository.php' => "class UserRepository implements Repository\n{\n    public function findActive() {}\n}",
    'Models/Comment.php' => <<<'PHP'
        class Comment extends \Illuminate\Database\Eloquent\Model
        {
            public function post()
            {
                return $this->belongsTo(Post::class);
            }
        }
        PHP,
    'Models/Post.php' => "class Post extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    public function publish() {}\n}",
];

it('follows calls on a variable that holds what a property holds, as the property states or the framework gives it', function (string $method, array $expected): void {
    expect(reach(READ_PROPERTIES, 'App\Services\OrderService', $method, 1))->toBe($expected);
})->with([
    'a property of the object itself, as each class of its type that declares the method' => ['own', [
        'App\Services\OrderService::own on App\Services\OrderService (0)',
        'App\Repositories\OrderRepository::findOpen on App\Repositories\OrderRepository (1)',
    ]],
    'a property of another variable' => ['ofVariable', [
        'App\Services\OrderService::ofVariable on App\Services\OrderService (0)',
        'App\Services\Customer::notify on App\Services\Customer (1)',
    ]],
    'a property of a property, read through ?->' => ['chain', [
        'App\Services\OrderService::chain on App\Services\OrderService (0)',
        'App\Services\Customer::notify on App\Services\Customer (1)',
    ]],
    'a property of the variable itself' => ['again', [
        'App\Services\OrderService::again on App\Services\OrderService (0)',
        'App\Services\Node::visit on App\Services\Node (1)',
    ]],
    'a relation of a model' => ['relation', [
        'App\Services\OrderService::relation on App\Services\OrderService (0)',
        'App\Models\Post::publish on App\Models\Post (1)',
    ]],
    'a property nothing declares' => ['undeclared', [
        'App\Services\OrderService::undeclared on App\Services\OrderService (0)',
    ]],
]);

const VAR_TAGS = [
    'Services/OrderService.php' => <<<'PHP'
        use App\Repositories\OrderRepository;
        use App\Repositories\Repository;
        use App\Repositories\UserRepository;

        class OrderService
        {
            public function __construct(protected Repository $repository) {}

            public function narrowed()
            {
                /** @var OrderRepository $repository */
                $repository = $this->repository;

                return $repository->find();
            }

            public function untold()
            {
                /** @var Customer $customer */
                $customer = $this->route('customer');
                $customer->notify();
            }

            public function loop(array $customers)
            {
                /** @var Customer $customer */
                foreach ($customers as $customer) {
                    $customer->notify();
                }
            }

            public function created()
            {
                /** @var Repository $repository */
                $repository = new UserRepository();
                $repository->find();
            }

            public function template()
            {
                /** @var TRepository $repository */
                $repository = $this->repository;

                return $repository->find();
            }
        }
        PHP,
    'Services/Customer.php' => "class Customer\n{\n    public function notify() {}\n}",
    'Repositories/Repository.php' => 'interface Repository {}',
    'Repositories/OrderRepository.php' => "class OrderRepository implements Repository\n{\n    public function find() {}\n}",
    'Repositories/UserRepository.php' => "class UserRepository implements Repository\n{\n    public function find() {}\n}",
];

it('follows calls on a variable as an inline @var tag states its class, as PHPStan reads the tag', function (string $method, array $expected): void {
    expect(reach(VAR_TAGS, 'App\Services\OrderService', $method, 1))->toBe($expected);
})->with([
    'a tag above an assignment, in place of the interface of the property it reads' => ['narrowed', [
        'App\Services\OrderService::narrowed on App\Services\OrderService (0)',
        'App\Repositories\OrderRepository::find on App\Repositories\OrderRepository (1)',
    ]],
    'a tag above an assignment the code tells nothing of' => ['untold', [
        'App\Services\OrderService::untold on App\Services\OrderService (0)',
        'App\Services\Customer::notify on App\Services\Customer (1)',
    ]],
    'a tag of the variable of a loop' => ['loop', [
        'App\Services\OrderService::loop on App\Services\OrderService (0)',
        'App\Services\Customer::notify on App\Services\Customer (1)',
    ]],
    'a tag above new, whose very class the code shows' => ['created', [
        'App\Services\OrderService::created on App\Services\OrderService (0)',
        'App\Repositories\UserRepository::find on App\Repositories\UserRepository (1)',
    ]],
    'a tag that names no class of the project, as a template' => ['template', [
        'App\Services\OrderService::template on App\Services\OrderService (0)',
        'App\Repositories\OrderRepository::find on App\Repositories\OrderRepository (1)',
        'App\Repositories\UserRepository::find on App\Repositories\UserRepository (1)',
    ]],
]);

it('takes an object created with new, or a class called statically, as that very class, which no binding of the container replaces', function (): void {
    $classes = [
        'Http/Controllers/PaymentController.php' => <<<'PHP'
            use App\Jobs\SettleInvoice;
            use App\Services\Gateway;

            class PaymentController
            {
                public function store(Gateway $injected)
                {
                    $injected->charge();
                    $created = new Gateway();
                    $created->refund();
                    (new Gateway())->capture();
                    Gateway::fee();
                    app(Gateway::class)->authorize();
                    SettleInvoice::dispatch();
                    dispatch(new SettleInvoice());
                }
            }
            PHP,
        'Providers/AppServiceProvider.php' => <<<'PHP'
            use App\Jobs\SettleInvoice;
            use App\Jobs\SettleInvoiceLater;
            use App\Services\Gateway;
            use App\Services\StripeGateway;

            class AppServiceProvider extends \Illuminate\Support\ServiceProvider
            {
                public function register(): void
                {
                    $this->app->bind(Gateway::class, StripeGateway::class);
                    $this->app->bind(SettleInvoice::class, SettleInvoiceLater::class);
                }
            }
            PHP,
        'Services/Gateway.php' => "class Gateway\n{\n    public function charge() {}\n\n    public function refund() {}\n\n    public function capture() {}\n\n    public static function fee() {}\n\n    public function authorize() {}\n}",
        'Services/StripeGateway.php' => "class StripeGateway extends Gateway\n{\n    public function charge() {}\n\n    public function refund() {}\n\n    public function capture() {}\n\n    public static function fee() {}\n\n    public function authorize() {}\n}",
        'Jobs/SettleInvoice.php' => "class SettleInvoice implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    use \\Illuminate\\Foundation\\Bus\\Dispatchable;\n\n    public function handle() {}\n}",
        'Jobs/SettleInvoiceLater.php' => "class SettleInvoiceLater extends SettleInvoice\n{\n    public function handle() {}\n}",
    ];

    $reached = array_filter(reach($classes, 'App\Http\Controllers\PaymentController', 'store', 1), static fn(string $line): bool => ! str_contains($line, '::middleware') && ! str_contains($line, 'PaymentController::store'));

    expect(array_values($reached))->toBe([
        'App\Services\Gateway::charge on App\Services\Gateway (1)',
        'App\Services\StripeGateway::charge on App\Services\StripeGateway (1)',
        'App\Services\Gateway::refund on App\Services\Gateway (1)',
        'App\Services\Gateway::capture on App\Services\Gateway (1)',
        'App\Services\Gateway::fee on App\Services\Gateway (1)',
        'App\Services\Gateway::authorize on App\Services\Gateway (1)',
        'App\Services\StripeGateway::authorize on App\Services\StripeGateway (1)',
        'App\Jobs\SettleInvoice::handle on App\Jobs\SettleInvoice (1)',
    ]);
});

it('reaches from each of several methods in turn', function (): void {
    $root = temporaryProject([
        'app/Jobs/SendInvoice.php' => classFile('App\Jobs', "class SendInvoice\n{\n    public function handle(\\App\\Services\\Ledger \$ledger)\n    {\n        \$ledger->record();\n    }\n\n    public function failed(\\App\\Services\\Ledger \$ledger)\n    {\n        \$ledger->reverse();\n    }\n}"),
        'app/Services/Ledger.php' => classFile('App\Services', "class Ledger\n{\n    public function record() {}\n\n    public function reverse() {}\n}"),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $graph = callGraph($project, services()->classIndexer()->index($project, new Diagnostics()->scope('classes')));

        expect(array_map(static fn(ReachedMethod $reached): string => "{$reached->method->owner->name}::{$reached->method->name} ({$reached->hops})", $graph->reachAll('App\Jobs\SendInvoice', ['handle', 'failed'])))->toBe([
            'App\Jobs\SendInvoice::handle (0)',
            'App\Services\Ledger::record (1)',
            'App\Jobs\SendInvoice::failed (0)',
            'App\Services\Ledger::reverse (1)',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('tells the calls a method makes of methods the project does not declare, each with the class it is made on and its line', function (): void {
    $root = temporaryProject([
        'app/Models/Post.php' => "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass Post extends Model\n{\n    public function publish(): void\n    {\n        \$this->save();\n        \$this->title();\n    }\n\n    public function title(): string\n    {\n        return 'title';\n    }\n}\n",
        'app/Http/Controllers/PostController.php' => <<<'PHP'
            <?php

            namespace App\Http\Controllers;

            use App\Models\Post;
            use App\Services\Clock;

            class PostController
            {
                public function update(Post $post, Clock $clock, $id)
                {
                    $post->update(['title' => 'New']);
                    $post->publish();
                    Post::create([]);
                    Post::where('draft', true)->delete();
                    Post::findOrFail($id)->touch();
                    $clock->now();
                    $unknown->save();
                }
            }
            PHP,
        'app/Services/Clock.php' => "<?php\n\nnamespace App\\Services;\n\nclass Clock extends \\Carbon\\Factory {}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $graph = callGraph($project, $classes);
        $calls = static fn(ReachedMethod $method): array => array_map(
            static fn(FrameworkCall $call): string => "{$call->class}::{$call->method} on {$call->on->value} at {$call->line}",
            $graph->frameworkCalls($method),
        );
        $reached = $graph->reach('App\Http\Controllers\PostController', 'update', 1);

        expect($calls($reached[0]))->toBe([
            'App\Models\Post::update on instance at 12',
            'App\Models\Post::create on class at 14',
            'App\Models\Post::delete on query at 15',
            'App\Models\Post::where on class at 15',
            'App\Models\Post::touch on instance at 16',
            'App\Models\Post::findOrFail on class at 16',
            'App\Services\Clock::now on instance at 17',
        ])
            ->and("{$reached[1]->method->owner->name}::{$reached[1]->method->name}")->toBe('App\Models\Post::publish')
            ->and($calls($reached[1]))->toBe(['App\Models\Post::save on instance at 11']);
    } finally {
        removeDirectory($root);
    }
});
