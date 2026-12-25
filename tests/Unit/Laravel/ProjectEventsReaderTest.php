<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\ProjectDispatch;
use Nexus\Php\HandoverKind;
use Nexus\Php\ReachedMethod;

/**
 * @return array<string, string> an application whose listeners Laravel finds in each way it
 *                               offers: discovered, listed by a provider, and mapped by a
 *                               subscriber
 */
function eventsProject(): array
{
    $class = static fn(string $namespace, string $declaration): string => "<?php\n\nnamespace {$namespace};\n\nuse App\\Events\\BillingEvent;\nuse App\\Events\\InvoicePaid;\nuse App\\Events\\OrderShipped;\n\n{$declaration}\n";

    return [
        'bootstrap/app.php' => "<?php\n\nuse Illuminate\\Foundation\\Application;\n\nreturn Application::configure(basePath: dirname(__DIR__))\n    ->withEvents(discover: [__DIR__ . '/../app/Listeners', __DIR__ . '/../app/Domain/*/Listeners', \$modules])\n    ->create();\n",
        'app/Events/BillingEvent.php' => $class('App\Events', 'interface BillingEvent {}'),
        'app/Events/InvoicePaid.php' => $class('App\Events', 'class InvoicePaid implements BillingEvent {}'),
        'app/Events/OrderShipped.php' => $class('App\Events', 'class OrderShipped {}'),
        'app/Listeners/SendReceipt.php' => $class('App\Listeners', <<<'PHP'
            class SendReceipt
            {
                public function handle(InvoicePaid $event) {}

                public function handleShipment(OrderShipped|InvoicePaid $event) {}

                protected function handleQuietly(InvoicePaid $event) {}

                public function handleLater() {}

                public function notify(InvoicePaid $event) {}
            }
            PHP),
        'app/Listeners/AuditListener.php' => $class('App\Listeners', "abstract class AuditListener\n{\n    public function handle(BillingEvent \$event) {}\n}"),
        'app/Listeners/AuditBilling.php' => $class('App\Listeners', 'class AuditBilling extends AuditListener {}'),
        'app/Listeners/NotifyWarehouse.php' => $class('App\Listeners', "class NotifyWarehouse\n{\n    public function handle(OrderShipped \$event) {}\n}"),
        'app/Listeners/InvoiceSubscriber.php' => $class('App\Listeners', "class InvoiceSubscriber\n{\n    public function subscribe(\$events): array\n    {\n        return [InvoicePaid::class => 'paid'];\n    }\n\n    public function paid(InvoicePaid \$event) {}\n}"),
        'app/Domain/Billing/Listeners/ArchiveInvoice.php' => $class('App\Domain\Billing\Listeners', "class ArchiveInvoice\n{\n    public function __invoke(InvoicePaid \$event) {}\n}"),
        'app/Providers/EventServiceProvider.php' => $class('App\Providers', <<<'PHP'
            class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
            {
                protected $listen = [
                    OrderShipped::class => [\App\Listeners\NotifyWarehouse::class],
                    PAID => [\App\Listeners\SendReceipt::class],
                ];

                protected $subscribe = [\App\Listeners\InvoiceSubscriber::class, \App\Listeners\TeamSubscriber::class];

                public function boot(): void
                {
                    \Illuminate\Support\Facades\Event::subscribe($this->subscriber);
                    \Illuminate\Support\Facades\Event::listen(OrderShipped::class, $this->listener);
                    \Illuminate\Support\Facades\Event::listen(fn (OrderShipped $event) => null);
                }
            }
            PHP),
        'app/Listeners/TeamSubscriber.php' => $class('App\Listeners', "class TeamSubscriber\n{\n    public function subscribe(\$events): array\n    {\n        return \$this->map();\n    }\n}"),
    ];
}

it('reads the listeners Laravel runs for each event of the project', function (): void {
    $root = temporaryProject(eventsProject());

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $diagnostics = new Diagnostics();
        $events = services()->projectEventsReader()->read($classes, $project, $diagnostics->scope('events'));
        $code = projectCode($project, $classes, new ProjectDispatch($events, services()->handlerMethods(), services()->classRoles(), services()->modelWrites(), services()->apiResources()));
        $runs = static fn(string $event): array => array_map(static fn(ReachedMethod $run): string => "{$run->class}::{$run->method->name}", $code->dispatchedMethods($event, HandoverKind::Event));

        expect($runs('App\Events\InvoicePaid'))->toBe([
            'App\Listeners\InvoiceSubscriber::paid',
            'App\Domain\Billing\Listeners\ArchiveInvoice::__invoke',
            'App\Listeners\SendReceipt::handle',
            'App\Listeners\SendReceipt::handleShipment',
            'App\Listeners\AuditBilling::handle',
        ])->and($runs('App\Events\OrderShipped'))->toBe([
            'App\Listeners\NotifyWarehouse::handle',
            'App\Listeners\SendReceipt::handleShipment',
        ])->and(describeDiagnostics($diagnostics->all()))->toBe([
            'events app/Listeners/TeamSubscriber.php:11: Cannot read the listeners the subscriber App\\Listeners\\TeamSubscriber maps to events; they are not followed.',
            'events app/Providers/EventServiceProvider.php:13: Cannot read the event this registers listeners for; they are not followed.',
            'events app/Providers/EventServiceProvider.php:20: Cannot read the subscriber this registers; its listeners are not followed.',
            'events app/Providers/EventServiceProvider.php:21: Cannot read the listener registered for App\\Events\\OrderShipped; it is not followed.',
            'events bootstrap/app.php:6: Cannot read a directory Laravel discovers listeners in, or whether it discovers them; the listeners there are not followed.',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads the listeners and subscribers a provider lists through a constant of its own, and notes a list it cannot read', function (): void {
    $class = static fn(string $namespace, string $declaration): string => "<?php\n\nnamespace {$namespace};\n\nuse App\\Events\\OrderShipped;\n\n{$declaration}\n";
    $root = temporaryProject([
        'app/Events/OrderShipped.php' => $class('App\Events', 'class OrderShipped {}'),
        'app/Listeners/NotifyWarehouse.php' => $class('App\Listeners', "class NotifyWarehouse\n{\n    public function handle(OrderShipped \$event) {}\n}"),
        'app/Listeners/ShipmentSubscriber.php' => $class('App\Listeners', "class ShipmentSubscriber\n{\n    public function subscribe(\$events): array\n    {\n        return [OrderShipped::class => 'shipped'];\n    }\n\n    public function shipped(OrderShipped \$event) {}\n}"),
        'app/Providers/EventServiceProvider.php' => $class('App\Providers', <<<'PHP'
            class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
            {
                private const LISTEN = [OrderShipped::class => [\App\Listeners\NotifyWarehouse::class]];

                private const SUBSCRIBE = [\App\Listeners\ShipmentSubscriber::class];

                protected $listen = self::LISTEN;

                protected $subscribe = static::SUBSCRIBE;
            }
            PHP),
        'app/Providers/ModuleEventServiceProvider.php' => $class('App\Providers', <<<'PHP'
            class ModuleEventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
            {
                protected $listen = \App\Modules\Registry::LISTEN;

                protected $subscribe = \App\Modules\Registry::SUBSCRIBE;

                public function shouldDiscoverEvents(): bool
                {
                    return false;
                }
            }
            PHP),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $diagnostics = new Diagnostics();
        $events = services()->projectEventsReader()->read($classes, $project, $diagnostics->scope('events'));
        $listeners = array_map(static fn(Nexus\Laravel\EventListener $listener): string => "{$listener->event} {$listener->class}::{$listener->method}", $events->listeners);

        expect($listeners)->toContain('App\Events\OrderShipped App\Listeners\NotifyWarehouse::', 'App\Events\OrderShipped App\Listeners\ShipmentSubscriber::shipped')
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'events app/Providers/ModuleEventServiceProvider.php:9: Cannot read what $listen lists; the listeners it registers are not followed.',
                'events app/Providers/ModuleEventServiceProvider.php:11: Cannot read what $subscribe lists; the listeners it registers are not followed.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads the listeners of the traits a class uses, once for a trait two classes use, self there being the class', function (): void {
    $class = static fn(string $namespace, string $declaration): string => "<?php\n\nnamespace {$namespace};\n\nuse App\\Events\\InvoicePaid;\nuse App\\Events\\OrderShipped;\n\n{$declaration}\n";
    $root = temporaryProject([
        'app/Events/OrderShipped.php' => $class('App\Events', 'class OrderShipped {}'),
        'app/Events/InvoicePaid.php' => $class('App\Events', 'class InvoicePaid {}'),
        'app/Listeners/NotifyWarehouse.php' => $class('App\Listeners', "class NotifyWarehouse\n{\n    public function handle(OrderShipped \$event) {}\n}"),
        'app/Providers/Concerns/ListensToShipping.php' => $class('App\Providers\Concerns', <<<'PHP'
            trait ListensToShipping
            {
                protected $listen = [OrderShipped::class => [\App\Listeners\NotifyWarehouse::class]];

                public function boot(): void
                {
                    \Illuminate\Support\Facades\Event::listen(InvoicePaid::class, [self::class, 'paid']);
                }

                public function paid(InvoicePaid $event) {}
            }
            PHP),
        'app/Providers/EventServiceProvider.php' => $class('App\Providers', "class EventServiceProvider extends \\Illuminate\\Foundation\\Support\\Providers\\EventServiceProvider\n{\n    use Concerns\\ListensToShipping;\n}"),
        'app/Providers/ModuleEventServiceProvider.php' => $class('App\Providers', "class ModuleEventServiceProvider extends \\Illuminate\\Foundation\\Support\\Providers\\EventServiceProvider\n{\n    use Concerns\\ListensToShipping;\n}"),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $events = services()->projectEventsReader()->read($classes, $project, new Diagnostics()->scope('events'));
        $listeners = array_map(static fn(Nexus\Laravel\EventListener $listener): string => "{$listener->event} {$listener->class}::{$listener->method} {$listener->location}", $events->listeners);

        expect(array_values(array_filter($listeners, static fn(string $listener): bool => ! str_contains($listener, 'app/Listeners/'))))->toBe([
            'App\Events\OrderShipped App\Listeners\NotifyWarehouse:: app/Providers/Concerns/ListensToShipping.php:10',
            'App\Events\InvoicePaid App\Providers\EventServiceProvider::paid app/Providers/Concerns/ListensToShipping.php:14',
            'App\Events\InvoicePaid App\Providers\ModuleEventServiceProvider::paid app/Providers/Concerns/ListensToShipping.php:14',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads listen() and subscribe() only on the event dispatcher, however the code reaches it', function (): void {
    $class = static fn(string $namespace, string $declaration): string => "<?php\n\nnamespace {$namespace};\n\nuse App\\Events\\OrderShipped;\nuse App\\Listeners\\NotifyWarehouse;\nuse Illuminate\\Contracts\\Events\\Dispatcher;\n\n{$declaration}\n";
    $root = temporaryProject([
        'app/Events/OrderShipped.php' => $class('App\Events', 'class OrderShipped {}'),
        'app/Listeners/NotifyWarehouse.php' => $class('App\Listeners', "class NotifyWarehouse\n{\n    public function handle() {}\n\n    public function shipped() {}\n}"),
        'app/Listeners/ShipmentSubscriber.php' => $class('App\Listeners', <<<'PHP'
            class ShipmentSubscriber
            {
                public function subscribe($events): void
                {
                    $events->listen(OrderShipped::class, [self::class, 'shipped']);
                }

                public function shipped(OrderShipped $event) {}
            }
            PHP),
        'app/Providers/EventServiceProvider.php' => $class('App\Providers', <<<'PHP'
            class EventServiceProvider extends \Illuminate\Support\ServiceProvider
            {
                public function __construct($app, private Dispatcher $events, private \Redis $redis)
                {
                    parent::__construct($app);
                }

                public function boot(): void
                {
                    $this->events->listen(OrderShipped::class, NotifyWarehouse::class);
                    app('events')->listen(OrderShipped::class, [NotifyWarehouse::class, 'shipped']);
                    $this->app['events']->listen('orders.*', NotifyWarehouse::class);
                    $this->callAfterResolving('events', function (Dispatcher $dispatcher) {
                        $dispatcher->listen('orders.created', NotifyWarehouse::class);
                    });
                    $this->redis->subscribe(['orders'], fn ($message) => null);
                    $server = new \Swoole\Server('0.0.0.0');
                    $server->listen('0.0.0.0', 9502);
                }
            }
            PHP),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $diagnostics = new Diagnostics();
        $events = services()->projectEventsReader()->read($classes, $project, $diagnostics->scope('events'));
        $listeners = array_map(static fn(Nexus\Laravel\EventListener $listener): string => "{$listener->event} {$listener->class}::{$listener->method} {$listener->location}", $events->listeners);

        expect(array_values(array_filter($listeners, static fn(string $listener): bool => ! str_contains($listener, 'app/Listeners/NotifyWarehouse.php'))))->toBe([
            'App\Events\OrderShipped App\Listeners\ShipmentSubscriber::shipped app/Listeners/ShipmentSubscriber.php:13',
            'App\Events\OrderShipped App\Listeners\NotifyWarehouse:: app/Providers/EventServiceProvider.php:18',
            'App\Events\OrderShipped App\Listeners\NotifyWarehouse::shipped app/Providers/EventServiceProvider.php:19',
            'orders.* App\Listeners\NotifyWarehouse:: app/Providers/EventServiceProvider.php:20',
            'orders.created App\Listeners\NotifyWarehouse:: app/Providers/EventServiceProvider.php:22',
        ])->and($diagnostics->all())->toBe([]);
    } finally {
        removeDirectory($root);
    }
});

it('notes each registration it cannot read once, a spread and a listener it cannot see included', function (): void {
    $root = temporaryProject([
        'app/Providers/EventServiceProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers;

            use App\Listeners\ArchiveInvoice;
            use App\Listeners\SendReceipt;
            use Illuminate\Support\Facades\Event;

            class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
            {
                protected $listen = [
                    PAID => [SendReceipt::class, ArchiveInvoice::class],
                    ...parent::LISTEN,
                ];

                public function boot(): void
                {
                    Event::listen(...$this->pairs);
                    Event::listen($this->handler);
                }

                public function shouldDiscoverEvents(): bool
                {
                    return false;
                }
            }
            PHP,
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $diagnostics = new Diagnostics();
        services()->projectEventsReader()->read($classes, $project, $diagnostics->scope('events'));

        expect(describeDiagnostics($diagnostics->all()))->toBe([
            'events app/Providers/EventServiceProvider.php:12: Cannot read the event this registers listeners for; they are not followed.',
            'events app/Providers/EventServiceProvider.php:13: Cannot read the event this registers listeners for; they are not followed.',
            'events app/Providers/EventServiceProvider.php:18: Cannot read the event this registers listeners for; they are not followed.',
            'events app/Providers/EventServiceProvider.php:19: Cannot read the event this registers listeners for; they are not followed.',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('discovers the listeners in the root of the project when bootstrap/app.php names it', function (): void {
    $root = temporaryProject([
        'bootstrap/app.php' => "<?php\n\nuse Illuminate\\Foundation\\Application;\n\nreturn Application::configure(basePath: dirname(__DIR__))\n    ->withEvents(discover: [__DIR__ . '/..'])\n    ->create();\n",
        'app/Events/OrderShipped.php' => classFile('App\Events', 'class OrderShipped {}'),
        'app/Shipping/NotifyWarehouse.php' => classFile('App\Shipping', "class NotifyWarehouse\n{\n    public function handle(\\App\\Events\\OrderShipped \$event) {}\n}"),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $events = services()->projectEventsReader()->read($classes, $project, new Diagnostics()->scope('events'));

        expect(array_map(static fn(Nexus\Laravel\EventListener $listener): string => "{$listener->event} {$listener->class}::{$listener->method}", $events->listeners))
            ->toBe(['App\Events\OrderShipped App\Shipping\NotifyWarehouse::handle']);
    } finally {
        removeDirectory($root);
    }
});

it('discovers only the classes Laravel builds and that do not opt out, and notes one whose choice it cannot read', function (): void {
    $listener = static fn(string $class, string $more = ''): string => classFile('App\Listeners', "class {$class} {$more}\n{\n    public function handle(\\App\\Events\\InvoicePaid \$event) {}\n");
    $choosing = static fn(string $class, string $answer): string => $listener($class, 'implements \Illuminate\Contracts\Events\ShouldBeDiscovered') . "\n    public static function shouldBeDiscovered(): bool\n    {\n        return {$answer};\n    }\n}";
    $root = temporaryProject([
        'bootstrap/app.php' => "<?php\n\nreturn Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))->create();\n",
        'app/Events/InvoicePaid.php' => classFile('App\Events', 'class InvoicePaid {}'),
        'app/Listeners/SendReceipt.php' => $listener('SendReceipt') . '}',
        'app/Listeners/Registry.php' => $listener('Registry') . "\n    private function __construct() {}\n}",
        'app/Listeners/OptedOut.php' => $choosing('OptedOut', 'false'),
        'app/Listeners/OptedIn.php' => $choosing('OptedIn', 'true'),
        'app/Listeners/Configured.php' => $choosing('Configured', "config('events.discover')"),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $diagnostics = new Diagnostics();
        $events = services()->projectEventsReader()->read($classes, $project, $diagnostics->scope('events'));
        $classNames = array_map(static fn(Nexus\Laravel\EventListener $listener): ?string => $listener->class, $events->listeners);
        sort($classNames);

        expect($classNames)->toBe(['App\Listeners\Configured', 'App\Listeners\OptedIn', 'App\Listeners\SendReceipt'])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'events app/Listeners/Configured.php:10: Cannot read whether Laravel discovers App\Listeners\Configured, which its shouldBeDiscovered() tells; its listeners are followed.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

/**
 * @param array<string, string> $files more files, such as a provider
 *
 * @return list<string> the classes of the listeners Laravel discovers in a project whose
 *                      classes are named in many ways, each once, sorted, then the notes
 */
function discoveredIn(array $files = []): array
{
    $listener = static fn(string $namespace, string $class): string => classFile($namespace, "class {$class}\n{\n    public function handle(\\App\\Events\\InvoicePaid \$event) {}\n}");
    $root = temporaryProject($files + [
        'composer.json' => json_encode(['require' => ['laravel/framework' => '^13.0'], 'autoload' => ['psr-4' => ['Acme\\' => 'app/', 'Domain\\' => 'src/']]], JSON_THROW_ON_ERROR),
        'bootstrap/app.php' => "<?php\n\nreturn Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))\n    ->withEvents(discover: [__DIR__ . '/../app/Listeners', __DIR__ . '/../app/App', __DIR__ . '/../src/Listeners'])\n    ->create();\n",
        'app/Events/InvoicePaid.php' => classFile('Acme\Events', 'class InvoicePaid {}'),
        'app/Listeners/SendReceipt.php' => $listener('Acme\Listeners', 'SendReceipt'),
        'app/Listeners/archive-invoice.php' => $listener('Acme\Listeners', 'ArchiveInvoice'),
        'app/Listeners/Misnamed.php' => $listener('Acme\Listeners', 'NamedOtherwise'),
        'app/App/RecordPayment.php' => $listener('Acme\App', 'RecordPayment'),
        'src/Listeners/AuditInvoice.php' => $listener('Domain\Listeners', 'AuditInvoice'),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $diagnostics = new Diagnostics();
        $events = services()->projectEventsReader()->read($classes, $project, $diagnostics->scope('events'));
        $found = array_values(array_unique(array_map(static fn(Nexus\Laravel\EventListener $listener): string => (string) $listener->class, $events->listeners)));
        sort($found);

        return [...$found, ...describeDiagnostics($diagnostics->all())];
    } finally {
        removeDirectory($root);
    }
}

it('discovers a class only under the name Laravel guesses from the path of its file', function (): void {
    expect(discoveredIn())->toBe(['Acme\Listeners\ArchiveInvoice', 'Acme\Listeners\SendReceipt']);
});

it('discovers each class under its own name, and notes it, where the project sets how Laravel guesses the names', function (): void {
    $provider = classFile('Acme\Providers', "use Illuminate\\Foundation\\Events\\DiscoverEvents;\n\nclass AppServiceProvider extends \\Illuminate\\Support\\ServiceProvider\n{\n    public function boot(): void\n    {\n        DiscoverEvents::guessClassNamesUsing(fn(\$file, \$basePath) => \$file->getBasename('.php'));\n    }\n}");

    expect(discoveredIn(['app/Providers/AppServiceProvider.php' => $provider]))->toBe([
        'Acme\App\RecordPayment',
        'Acme\Listeners\ArchiveInvoice',
        'Acme\Listeners\NamedOtherwise',
        'Acme\Listeners\SendReceipt',
        'Domain\Listeners\AuditInvoice',
        'events app/Providers/AppServiceProvider.php:11: Laravel guesses the class of each file it discovers listeners in as this sets, which Nexus does not read; each class there is taken as discovered.',
    ]);
});
