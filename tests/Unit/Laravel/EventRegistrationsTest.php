<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\EventListener;
use Nexus\Laravel\EventSubscriber;
use Nexus\Php\ClassIndex;
use Nexus\Php\PhpFileParser;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * @return Class_ the class the code declares, its names resolved
 */
function registeringClass(string $code): Class_
{
    $source = "<?php\n\nnamespace App\\Providers;\n\nuse App\\Events\\InvoicePaid;\nuse App\\Events\\OrderShipped;\nuse App\\Listeners\\ArchiveInvoice;\nuse App\\Listeners\\SendReceipt;\nuse Illuminate\\Support\\Facades\\Event;\nuse function Illuminate\\Events\\queueable;\n\n{$code}\n";
    $class = new NodeFinder()->findFirstInstanceOf(new PhpFileParser()->parseCode($source), Class_::class);
    assert($class instanceof Class_);

    return $class;
}

/**
 * @param array<string, string> $files path => source
 *
 * @return ClassIndex the classes the files of a project declare
 */
function indexedClasses(array $files): ClassIndex
{
    $root = temporaryProject($files);

    try {
        return services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'));
    } finally {
        removeDirectory($root);
    }
}

/**
 * @param list<EventListener> $listeners
 *
 * @return list<string> each as `event => class@method`, a closure as `closure`, and what
 *                      Nexus cannot read as `?`, with its line
 */
function writtenListeners(array $listeners): array
{
    return array_map(
        static fn(EventListener $listener): string => ($listener->event ?? '?') . ' => ' . ($listener->isClosure ? 'closure' : ($listener->class ?? '?') . '@' . ($listener->method ?? 'handle')) . " ({$listener->location->line})",
        $listeners,
    );
}

it('reads the listeners a provider lists in each way Laravel takes them', function (): void {
    $provider = registeringClass(<<<'PHP'
        class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
        {
            protected $listen = [
                InvoicePaid::class => [
                    SendReceipt::class,
                    ArchiveInvoice::class . '@archive',
                    'App\Listeners\NotifyAccounting@handle',
                    [SendReceipt::class, 'queue'],
                ],
                OrderShipped::class => SendReceipt::class,
                'orders.*' => [SendReceipt::class],
                PAID_EVENT => [SendReceipt::class],
                OrderShipped::class . '' => [$listener],
            ];
        }
        PHP);

    expect(writtenListeners(services()->eventRegistrations()->listeners($provider, 'App\Providers\EventServiceProvider', 'app/Providers/EventServiceProvider.php')))->toBe([
        'App\Events\InvoicePaid => App\Listeners\SendReceipt@handle (16)',
        'App\Events\InvoicePaid => App\Listeners\ArchiveInvoice@archive (17)',
        'App\Events\InvoicePaid => App\Listeners\NotifyAccounting@handle (18)',
        'App\Events\InvoicePaid => App\Listeners\SendReceipt@queue (19)',
        'App\Events\OrderShipped => App\Listeners\SendReceipt@handle (21)',
        'orders.* => App\Listeners\SendReceipt@handle (22)',
        '? => ?@handle (23)',
        '? => ?@handle (24)',
    ]);
});

it('reads the listeners a class registers through the facade or the dispatcher', function (): void {
    $provider = registeringClass(<<<'PHP'
        class AppServiceProvider extends \Illuminate\Support\ServiceProvider
        {
            public function boot(\Illuminate\Contracts\Events\Dispatcher $events): void
            {
                Event::listen(InvoicePaid::class, SendReceipt::class);
                Event::listen([InvoicePaid::class, OrderShipped::class], [ArchiveInvoice::class, 'archive']);
                $events->listen(OrderShipped::class, listener: self::class . '@shipped');
                Event::listen(function (InvoicePaid|OrderShipped $event) {});
                Event::listen(queueable(fn (OrderShipped $event) => null));
                Event::listen(InvoicePaid::class, fn () => null);
                Event::listen($event, SendReceipt::class);
                Event::listen(InvoicePaid::class, $this->listener());
                Event::dispatch(new InvoicePaid());
            }
        }
        PHP);

    expect(writtenListeners(services()->eventRegistrations()->listeners($provider, 'App\Providers\AppServiceProvider', 'app/Providers/AppServiceProvider.php')))->toBe([
        'App\Events\InvoicePaid => App\Listeners\SendReceipt@handle (16)',
        'App\Events\InvoicePaid => App\Listeners\ArchiveInvoice@archive (17)',
        'App\Events\OrderShipped => App\Listeners\ArchiveInvoice@archive (17)',
        'App\Events\OrderShipped => App\Providers\AppServiceProvider@shipped (18)',
        'App\Events\InvoicePaid => closure (19)',
        'App\Events\OrderShipped => closure (19)',
        'App\Events\OrderShipped => closure (20)',
        'App\Events\InvoicePaid => closure (21)',
        '? => ?@handle (22)',
        'App\Events\InvoicePaid => ?@handle (23)',
    ]);
});

it('reads the subscribers a class registers and the listeners each maps', function (): void {
    $provider = registeringClass(<<<'PHP'
        class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
        {
            protected $subscribe = [\App\Listeners\InvoiceSubscriber::class, 'App\Listeners\OrderSubscriber'];

            public function boot(): void
            {
                Event::subscribe(\App\Listeners\TeamSubscriber::class);
                Event::subscribe($this->subscriber);
            }
        }
        PHP);
    $subscriber = registeringClass(<<<'PHP'
        class InvoiceSubscriber
        {
            public function subscribe(\Illuminate\Events\Dispatcher $events): array
            {
                return [
                    InvoicePaid::class => 'paid',
                    OrderShipped::class => ['shipped', SendReceipt::class, [ArchiveInvoice::class, 'archive']],
                ];
            }

            public function paid() {}

            public function shipped() {}
        }
        PHP);
    $classes = indexedClasses(['app/Listeners/InvoiceSubscriber.php' => "<?php\n\nnamespace App\\Listeners;\n\nclass InvoiceSubscriber\n{\n    public function paid() {}\n\n    public function shipped() {}\n}\n"]);
    $method = $subscriber->getMethod('subscribe');
    assert($method !== null);

    expect(array_map(static fn(EventSubscriber $subscriber): string => ($subscriber->class ?? '?') . " ({$subscriber->location->line})", services()->eventRegistrations()->subscribers($provider, 'App\Providers\EventServiceProvider', 'app/Providers/EventServiceProvider.php')))->toBe([
        'App\Listeners\InvoiceSubscriber (14)',
        'App\Listeners\OrderSubscriber (14)',
        'App\Listeners\TeamSubscriber (18)',
        '? (19)',
    ])->and(writtenListeners(services()->eventRegistrations()->subscribed($method, 'App\Listeners\InvoiceSubscriber', 'app/Listeners/InvoiceSubscriber.php', $classes) ?? []))->toBe([
        'App\Events\InvoicePaid => App\Listeners\InvoiceSubscriber@paid (17)',
        'App\Events\OrderShipped => App\Listeners\InvoiceSubscriber@shipped (18)',
        'App\Events\OrderShipped => App\Listeners\SendReceipt@handle (18)',
        'App\Events\OrderShipped => App\Listeners\ArchiveInvoice@archive (18)',
    ]);
});

it('tells a subscriber whose map it cannot read from one that maps nothing', function (string $body, ?array $expected): void {
    $subscriber = registeringClass("class TeamSubscriber\n{\n    public function subscribe(\$events)\n    {\n{$body}\n    }\n}");
    $method = $subscriber->getMethod('subscribe');
    assert($method !== null);

    expect(services()->eventRegistrations()->subscribed($method, 'App\Listeners\TeamSubscriber', 'app/Listeners/TeamSubscriber.php', new ClassIndex()))->toBe($expected);
})->with([
    'listeners registered on the dispatcher' => ['        $events->listen(InvoicePaid::class, SendReceipt::class);', []],
    'a map built at runtime' => ['        return $this->map();', null],
]);

it('keeps the name of an event as written, a leading backslash included, as the dispatcher keys it', function (): void {
    $provider = registeringClass(<<<'PHP'
        class EventServiceProvider
        {
            protected $listen = [
                '\App\Events\InvoicePaid' => [SendReceipt::class],
                'app\events\orderShipped' => [SendReceipt::class],
                \App\Events\InvoicePaid::class => ['\App\Listeners\ArchiveInvoice'],
            ];
        }
        PHP);

    expect(writtenListeners(services()->eventRegistrations()->listeners($provider, 'App\Providers\EventServiceProvider', 'app/Providers/EventServiceProvider.php')))->toBe([
        '\App\Events\InvoicePaid => App\Listeners\SendReceipt@handle (15)',
        'app\events\orderShipped => App\Listeners\SendReceipt@handle (16)',
        'App\Events\InvoicePaid => App\Listeners\ArchiveInvoice@handle (17)',
    ]);
});
