<?php

declare(strict_types=1);

use Nexus\Coverage\CoveredTest;
use Nexus\Coverage\TestCoverage;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\Graph;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\Affected;
use Nexus\Impact\CastedModels;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\ConfigChange;
use Nexus\Impact\ConfigReader;
use Nexus\Impact\ConfigReaders;
use Nexus\Impact\ProjectFacts;
use Nexus\Impact\SelectedTest;
use Nexus\Laravel\ConfigRead;

/**
 * @return array<string, string> a billing project whose invoice actions read config: one
 *                               itself, one through a service, one by a key built at runtime,
 *                               and one not at all
 */
function configBilling(): array
{
    $routes = json_encode(array_map(
        static fn(string $method): array => ['domain' => null, 'method' => 'GET|HEAD', 'uri' => "invoices/{$method}", 'name' => null, 'action' => "App\\Http\\Controllers\\InvoiceController@{$method}", 'middleware' => ['web']],
        ['index', 'send', 'export', 'show'],
    ), JSON_THROW_ON_ERROR);

    return [
        'artisan' => "<?php\n\necho " . var_export($routes, true) . ";\n",
        'app/Http/Controllers/InvoiceController.php' => <<<'PHP'
            <?php

            namespace App\Http\Controllers;

            use App\Services\Mailer;
            use App\Support\Settings;

            class InvoiceController
            {
                public function index()
                {
                    return config('billing.per_page');
                }

                public function send(Mailer $mailer)
                {
                    return $mailer->send();
                }

                public function export(string $format)
                {
                    return Settings::read("billing.exports.{$format}");
                }

                public function show()
                {
                    return 'invoice';
                }
            }
            PHP,
        'app/Services/Mailer.php' => "<?php\n\nnamespace App\\Services;\n\nuse Illuminate\\Support\\Facades\\Config;\n\nfinal class Mailer\n{\n    public function send()\n    {\n        return Config::string('mail.from.address');\n    }\n}\n",
        'app/Support/Settings.php' => "<?php\n\nnamespace App\\Support;\n\nfinal class Settings\n{\n    public static function read(string \$key)\n    {\n        return config(\$key);\n    }\n}\n",
    ];
}

it('reads which methods of the project read which config keys, and notes a key built with no written text', function (): void {
    $root = temporaryProject(configBilling());

    try {
        $context = collectIn($root);
        $diagnostics = new Diagnostics();
        $readers = services()->configReadersReader()->read($context->classes, $context->project, $diagnostics->scope('config'));
        $change = new ConfigChange('mail.from', new SourceLocation('config/mail.php', 3));

        expect(array_keys($readers->byMethod))->toBe(['app\http\controllers\invoicecontroller::index', 'app\services\mailer::send', 'app\support\settings::read'])
            ->and(array_map(static fn(ConfigReader $reader): string => "{$reader->class}::{$reader->method}", $readers->readersOf($change)))
            ->toBe(['App\Services\Mailer::send', 'App\Support\Settings::read'])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'config app/Support/Settings.php:9: App\Support\Settings::read() reads a config key built at runtime. A change to any config value counts as reaching it.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('follows a changed config value to the actions that read it, sure only of an action that reads the key itself', function (string $key, array $expected): void {
    $root = temporaryProject(configBilling());

    try {
        $context = collectIn($root, routeCollector(), actionCollector());
        $affected = services()->propagator()->propagate(
            new ChangeSet(config: [new ConfigChange($key, new SourceLocation('config/billing.php', 4))]),
            $context->graph,
            $context->classes,
            projectFacts($context->graph, $context->classes, $context->project),
        );

        expect(array_map(static fn(Affected $affected): string => "{$affected->node->id} ({$affected->confidence->value}) from " . implode(' > ', $affected->path), $affected))->toBe($expected);
    } finally {
        removeDirectory($root);
    }
})->with([
    'a key an action reads itself, and a runtime key' => ['billing.per_page', [
        'route:GET /invoices/export (inferred) from config:billing.per_page > action:App\Http\Controllers\InvoiceController@export > route:GET /invoices/export',
        'route:GET /invoices/index (certain) from config:billing.per_page > action:App\Http\Controllers\InvoiceController@index > route:GET /invoices/index',
        'action:App\Http\Controllers\InvoiceController@export (inferred) from config:billing.per_page > action:App\Http\Controllers\InvoiceController@export',
        'action:App\Http\Controllers\InvoiceController@index (certain) from config:billing.per_page > action:App\Http\Controllers\InvoiceController@index',
    ]],
    'a whole file, which may leave the value an action reads as it was' => ['billing', [
        'route:GET /invoices/export (inferred) from config:billing > action:App\Http\Controllers\InvoiceController@export > route:GET /invoices/export',
        'route:GET /invoices/index (inferred) from config:billing > action:App\Http\Controllers\InvoiceController@index > route:GET /invoices/index',
        'action:App\Http\Controllers\InvoiceController@export (inferred) from config:billing > action:App\Http\Controllers\InvoiceController@export',
        'action:App\Http\Controllers\InvoiceController@index (inferred) from config:billing > action:App\Http\Controllers\InvoiceController@index',
    ]],
    'a key a service reads' => ['mail', [
        'route:GET /invoices/export (inferred) from config:mail > action:App\Http\Controllers\InvoiceController@export > route:GET /invoices/export',
        'route:GET /invoices/send (inferred) from config:mail > action:App\Http\Controllers\InvoiceController@send > route:GET /invoices/send',
        'action:App\Http\Controllers\InvoiceController@export (inferred) from config:mail > action:App\Http\Controllers\InvoiceController@export',
        'action:App\Http\Controllers\InvoiceController@send (inferred) from config:mail > action:App\Http\Controllers\InvoiceController@send',
    ]],
]);

it('picks the tests that ran a method that reads a changed config value, or its file when no method reads it', function (): void {
    $root = temporaryProject(configBilling());

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $readers = new ConfigReaders([
            'app\services\mailer::send' => new ConfigReader('App\Services\Mailer', 'send', [new ConfigRead('mail.from.address', false, 11)]),
            'app\support\settings::read' => new ConfigReader('App\Support\Settings', 'read', [new ConfigRead('billing.', true, 9)]),
            'app\http\controllers\invoicecontroller::index' => new ConfigReader('App\Http\Controllers\InvoiceController', 'index', [new ConfigRead('billing', false, 12)]),
        ]);
        $coverage = new TestCoverage(
            [
                't1' => new CoveredTest('t1', 'it sends an invoice', 'tests/SendTest.php'),
                't2' => new CoveredTest('t2', 'it exports invoices', 'tests/ExportTest.php'),
                't3' => new CoveredTest('t3', 'it boots', 'tests/BootTest.php'),
                't4' => new CoveredTest('t4', 'it lists invoices', 'tests/ListTest.php'),
            ],
            ['app\services\mailer::send' => ['t1'], 'app\support\settings::read' => ['t2'], 'app\http\controllers\invoicecontroller::index' => ['t4']],
            ['app/Services/Mailer.php' => ['t1'], 'app/Support/Settings.php' => ['t2'], 'config/queue.php' => ['t3'], 'app/Http/Controllers/InvoiceController.php' => ['t4']],
        );
        $changes = new ChangeSet(config: [
            new ConfigChange('billing.exports.csv', new SourceLocation('config/billing.php', 6)),
            new ConfigChange('mail', new SourceLocation('config/mail.php', 2)),
            new ConfigChange('queue.default', new SourceLocation('config/queue.php', 3)),
        ]);
        $facts = new ProjectFacts(callGraph($project, $classes), new CastedModels(), $readers);
        $selection = services()->testSelector()->select(analysisResult($project, new Graph(), classes: $classes), $changes, [], $coverage, $facts);

        expect(array_map(static fn(SelectedTest $selected): string => "{$selected->test->name}, {$selected->confidence->value}, {$selected->because}", $selection->tests))->toBe([
            'it sends an invoice, inferred, ran App\Services\Mailer::send, which reads mail.from.address',
            'it exports invoices, inferred, ran App\Support\Settings::read, which reads a config key built at runtime, billing.exports.csv perhaps',
            'it boots, observed, ran config/queue.php',
            'it lists invoices, observed, ran App\Http\Controllers\InvoiceController::index, which reads billing',
        ])->and($selection->untested)->toBe([]);
    } finally {
        removeDirectory($root);
    }
});
