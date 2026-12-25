<?php

declare(strict_types=1);

use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;

it('adds the classes Laravel runs as jobs, linked to the models their code uses', function (): void {
    $root = temporaryProject([
        'app/Models/Invoice.php' => classFile('App\Models', 'class Invoice extends \Illuminate\Database\Eloquent\Model {}'),
        'app/Models/Customer.php' => classFile('App\Models', 'class Customer extends \Illuminate\Database\Eloquent\Model {}'),
        'app/Jobs/SendInvoice.php' => classFile('App\Jobs', <<<'PHP'
            use App\Models\Customer;
            use App\Models\Invoice;

            class SendInvoice implements \Illuminate\Contracts\Queue\ShouldQueue
            {
                use \Illuminate\Foundation\Queue\Queueable;

                public function handle(\App\Services\Ledger $ledger)
                {
                    Invoice::query();
                    $ledger->record();
                }

                public function failed()
                {
                    Customer::query();
                }
            }
            PHP),
        'app/Services/Ledger.php' => classFile('App\Services', "class Ledger\n{\n    public function record()\n    {\n        \\App\\Models\\Customer::query();\n    }\n}"),
        'app/Jobs/ArchiveInvoice.php' => classFile('App\Jobs', "class ArchiveInvoice\n{\n    use \\Illuminate\\Foundation\\Bus\\Dispatchable;\n\n    public function __invoke() {}\n}"),
        'app/Jobs/BaseJob.php' => classFile('App\Jobs', "abstract class BaseJob implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle() {}\n}"),
        'app/Jobs/RetryInvoice.php' => classFile('App\Jobs', 'class RetryInvoice extends BaseJob {}'),
        'app/Jobs/Unfinished.php' => classFile('App\Jobs', 'class Unfinished implements \Illuminate\Contracts\Queue\ShouldQueue {}'),
        'app/Console/Commands/PruneInvoices.php' => classFile('App\Console\Commands', "class PruneInvoices extends \\Illuminate\\Console\\Command\n{\n    public function handle() {}\n}"),
        'app/Mail/InvoiceMail.php' => classFile('App\Mail', "class InvoiceMail extends \\Illuminate\\Mail\\Mailable implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    use \\Illuminate\\Bus\\Queueable;\n\n    public function handle() {}\n}"),
        'app/Listeners/SendReceipt.php' => classFile('App\Listeners', "class SendReceipt implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle(\\App\\Events\\InvoicePaid \$event) {}\n}"),
        'bootstrap/app.php' => "<?php\n\nreturn Illuminate\\Foundation\\Application::configure(basePath: dirname(__DIR__))->create();\n",
    ]);

    try {
        $graph = collectIn($root, modelCollector(), services()->jobCollector())->graph;

        expect(describeNodes($graph, NodeKind::Job, ['method', 'methods']))->toBe([
            'job:App\Jobs\ArchiveInvoice method=__invoke methods=__invoke',
            'job:App\Jobs\RetryInvoice method=handle methods=handle',
            'job:App\Jobs\SendInvoice method=handle methods=handle,failed',
        ])->and(array_map(static fn(Node $node): string => "{$node->id} at {$node->location}", $graph->nodes(NodeKind::Job)))->toBe([
            'job:App\Jobs\ArchiveInvoice at app/Jobs/ArchiveInvoice.php:5',
            'job:App\Jobs\RetryInvoice at app/Jobs/RetryInvoice.php:5',
            'job:App\Jobs\SendInvoice at app/Jobs/SendInvoice.php:8',
        ])->and(describeEdges($graph, EdgeKind::Uses))->toBe([
            'job:App\Jobs\SendInvoice -> model:App\Models\Customer (certain)',
            'job:App\Jobs\SendInvoice -> model:App\Models\Invoice (certain)',
        ]);
    } finally {
        removeDirectory($root);
    }
});
