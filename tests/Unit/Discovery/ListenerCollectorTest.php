<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostic;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;

it('adds the listeners of the events by the classes the project declares, linked to the models their code uses', function (): void {
    $root = temporaryProject([
        'bootstrap/app.php' => "<?php\n\nreturn Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))->create();\n",
        'app/Models/Invoice.php' => classFile('App\Models', 'class Invoice extends \Illuminate\Database\Eloquent\Model {}'),
        'app/Events/InvoicePaid.php' => classFile('App\Events', 'class InvoicePaid {}'),
        'app/Events/InvoiceVoided.php' => classFile('App\Events', 'class InvoiceVoided {}'),
        'app/Listeners/SendReceipt.php' => classFile('App\Listeners', <<<'PHP'
            use App\Events\InvoicePaid;
            use App\Events\InvoiceVoided;

            class SendReceipt implements \Illuminate\Contracts\Queue\ShouldQueue
            {
                public function handle(InvoicePaid|InvoiceVoided $event)
                {
                    \App\Models\Invoice::query();
                }

                public function failed() {}
            }
            PHP),
        'app/Accounting/NotifyAccounting.php' => classFile('App\Accounting', "class NotifyAccounting\n{\n    public function record(\\App\\Events\\InvoicePaid \$event) {}\n}"),
        'app/Providers/EventServiceProvider.php' => classFile('App\Providers', <<<'PHP'
            use App\Accounting\NotifyAccounting;
            use App\Events\InvoicePaid;

            class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
            {
                protected $listen = [
                    InvoicePaid::class => [
                        'app\accounting\notifyaccounting@record',
                        [NotifyAccounting::class, 'missing'],
                        \SocialiteProviders\Manager\SocialiteWasCalled::class,
                    ],
                ];
            }
            PHP),
    ]);

    try {
        $context = collectIn($root, modelCollector(), services()->listenerCollector());
        $notices = array_values(array_filter($context->diagnostics->all(), static fn(Diagnostic $diagnostic): bool => $diagnostic->source === 'listeners'));

        expect(describeNodes($context->graph, NodeKind::Listener, ['methods', 'events']))->toBe([
            'listener:App\Accounting\NotifyAccounting@record methods=record events=App\Events\InvoicePaid',
            'listener:App\Listeners\SendReceipt@handle methods=handle,failed events=App\Events\InvoicePaid,App\Events\InvoiceVoided',
        ])->and(array_map(static fn(Node $node): string => "{$node->id} at {$node->location}", $context->graph->nodes(NodeKind::Listener)))->toBe([
            'listener:App\Accounting\NotifyAccounting@record at app/Accounting/NotifyAccounting.php:7',
            'listener:App\Listeners\SendReceipt@handle at app/Listeners/SendReceipt.php:10',
        ])->and(describeEdges($context->graph, EdgeKind::Uses))->toBe([
            'listener:App\Listeners\SendReceipt@handle -> model:App\Models\Invoice (certain)',
        ])->and(describeDiagnostics($notices))->toBe([
            'listeners app/Providers/EventServiceProvider.php:13: App\Accounting\NotifyAccounting has neither missing() nor __invoke(), which Laravel runs for App\Events\InvoicePaid; the listener is not followed.',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('adds a listener named by an interface as each class the container may build for it, and notes one it builds none for or that takes its method from outside the project', function (): void {
    $root = temporaryProject([
        'app/Models/Invoice.php' => classFile('App\Models', 'class Invoice extends \Illuminate\Database\Eloquent\Model {}'),
        'app/Events/InvoicePaid.php' => classFile('App\Events', 'class InvoicePaid {}'),
        'app/Contracts/RecordsInvoices.php' => classFile('App\Contracts', 'interface RecordsInvoices {}'),
        'app/Contracts/ArchivesInvoices.php' => classFile('App\Contracts', 'interface ArchivesInvoices {}'),
        'app/Listeners/InvoiceRecorder.php' => classFile('App\Listeners', "class InvoiceRecorder implements \\App\\Contracts\\RecordsInvoices\n{\n    public function handle(\$event)\n    {\n        \\App\\Models\\Invoice::query();\n    }\n}"),
        'app/Listeners/AuditInvoice.php' => classFile('App\Listeners', 'class AuditInvoice extends \Spatie\EventSourcing\EventHandlers\Projectors\Projector {}'),
        'app/Providers/EventServiceProvider.php' => classFile('App\Providers', <<<'PHP'
            use App\Events\InvoicePaid;

            class EventServiceProvider extends \Illuminate\Foundation\Support\Providers\EventServiceProvider
            {
                protected $listen = [
                    InvoicePaid::class => [\App\Contracts\RecordsInvoices::class, \App\Listeners\AuditInvoice::class, \App\Contracts\ArchivesInvoices::class],
                ];

                public function shouldDiscoverEvents(): bool
                {
                    return false;
                }
            }
            PHP),
    ]);

    try {
        $context = collectIn($root, modelCollector(), services()->listenerCollector());
        $notices = array_values(array_filter($context->diagnostics->all(), static fn(Diagnostic $diagnostic): bool => $diagnostic->source === 'listeners'));

        expect(describeNodes($context->graph, NodeKind::Listener, ['methods', 'events']))->toBe([
            'listener:App\Listeners\InvoiceRecorder@handle methods=handle events=App\Events\InvoicePaid',
        ])->and(describeEdges($context->graph, EdgeKind::Uses))->toBe([
            'listener:App\Listeners\InvoiceRecorder@handle -> model:App\Models\Invoice (certain)',
        ])->and(describeDiagnostics($notices))->toBe([
            'listeners app/Providers/EventServiceProvider.php:10: App\Listeners\AuditInvoice has neither handle() nor __invoke() in the project and may take one from Spatie\EventSourcing\EventHandlers\Projectors\Projector, outside it; the listener of App\Events\InvoicePaid is not followed.',
            'listeners app/Providers/EventServiceProvider.php:10: The service container builds no class of the project for App\Contracts\ArchivesInvoices, a listener of App\Events\InvoicePaid; it is not followed.',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('adds each method of an observer Laravel runs for a model as a listener of the events of the model', function (): void {
    $root = temporaryProject([
        'app/Models/Invoice.php' => classFile('App\Models', <<<'PHP'
            #[\Illuminate\Database\Eloquent\Attributes\ObservedBy(\App\Observers\InvoiceObserver::class)]
            class Invoice extends \Illuminate\Database\Eloquent\Model {}
            PHP),
        'app/Models/CreditNote.php' => classFile('App\Models', 'class CreditNote extends \Illuminate\Database\Eloquent\Model {}'),
        'app/Models/Ledger.php' => classFile('App\Models', 'class Ledger extends \Illuminate\Database\Eloquent\Model {}'),
        'app/Observers/InvoiceObserver.php' => classFile('App\Observers', <<<'PHP'
            class InvoiceObserver
            {
                public function created(\App\Models\Invoice $invoice)
                {
                    \App\Models\Ledger::query()->create([]);
                }

                public function deleted() {}

                public function archive() {}
            }
            PHP),
        'app/Providers/AppServiceProvider.php' => classFile('App\Providers', <<<'PHP'
            class AppServiceProvider extends \Illuminate\Support\ServiceProvider
            {
                public function boot(): void
                {
                    \App\Models\CreditNote::observe(\App\Observers\InvoiceObserver::class);
                    \App\Models\CreditNote::observe(\Spatie\Activitylog\ActivityObserver::class);
                }
            }
            PHP),
    ]);

    try {
        $context = collectIn($root, modelCollector(), services()->listenerCollector());

        expect(describeNodes($context->graph, NodeKind::Listener, ['methods', 'events']))->toBe([
            'listener:App\Observers\InvoiceObserver@created methods=created events=eloquent.created: App\Models\CreditNote,eloquent.created: App\Models\Invoice',
            'listener:App\Observers\InvoiceObserver@deleted methods=deleted events=eloquent.deleted: App\Models\CreditNote,eloquent.deleted: App\Models\Invoice',
        ])->and(describeEdges($context->graph, EdgeKind::Uses))->toBe([
            'listener:App\Observers\InvoiceObserver@created -> model:App\Models\Invoice (certain)',
            'listener:App\Observers\InvoiceObserver@created -> model:App\Models\Ledger (certain)',
        ])->and(array_filter($context->diagnostics->all(), static fn(Diagnostic $diagnostic): bool => $diagnostic->source === 'listeners'))->toBe([]);
    } finally {
        removeDirectory($root);
    }
});
