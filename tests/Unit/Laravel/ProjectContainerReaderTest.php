<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\ProjectContainer;

/**
 * @return array<string, string> an application whose providers bind its services in each way
 *                               Laravel offers, and whose facades stand for some of them
 */
function containerProject(): array
{
    return [
        'app/Providers/AppServiceProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers;

            use App\Contracts\Gateway;
            use App\Services\Billing;
            use App\Services\Ledger;
            use App\Services\Reports;
            use App\Services\StripeGateway;
            use App\Services\Tax;
            use Illuminate\Contracts\Foundation\Application;
            use Illuminate\Support\Facades\App;
            use Illuminate\Support\ServiceProvider;

            class AppServiceProvider extends ServiceProvider
            {
                public $bindings = [Gateway::class => StripeGateway::class];

                public $singletons = ['ledger' => Ledger::class];

                public function register(): void
                {
                    $this->app->singleton('billing', fn (): Billing => new Billing());
                    $this->app->bind('reports', function (Application $app) {
                        return $app->make(Reports::class);
                    });
                    $this->app->scopedIf('tax', static fn () => new Tax());
                    $this->app->alias('billing', 'payments');
                    App::instance('tax.rates', app(Tax::class));
                    app()->bind('audit', fn () => AuditFactory::make());
                    $this->app->singleton(Billing::class, fn () => Billing::fromConfig());
                    $this->app->bind(Ledger::class);

                    foreach (['a' => Ledger::class] as $name => $class) {
                        $this->app->bind($name, $class);
                    }

                    $this->app->bind(static function (Application $app): Gateway|Reports {
                        return $app->make(StripeGateway::class);
                    });
                    $this->app->singleton(fn () => new Tax());

                    $this->ldap->bind('cn=admin');
                }
            }
            PHP,
        'app/Facades/Billing.php' => "<?php\n\nnamespace App\\Facades;\n\nuse Illuminate\\Support\\Facades\\Facade;\n\nclass Billing extends Facade\n{\n    protected static function getFacadeAccessor()\n    {\n        return 'billing';\n    }\n}\n",
        'app/Facades/BaseFacade.php' => "<?php\n\nnamespace App\\Facades;\n\nuse Illuminate\\Support\\Facades\\Facade;\n\nabstract class BaseFacade extends Facade\n{\n    protected static function getFacadeAccessor(): string\n    {\n        return static::class;\n    }\n}\n",
        'app/Facades/Reports.php' => "<?php\n\nnamespace App\\Facades;\n\nuse App\\Services\\Reports as Service;\nuse Illuminate\\Support\\Facades\\Facade;\n\nclass Reports extends Facade\n{\n    protected static function getFacadeAccessor()\n    {\n        return Service::class;\n    }\n}\n",
        'app/Facades/Tax.php' => "<?php\n\nnamespace App\\Facades;\n\nclass Tax extends BaseFacade\n{\n}\n",
        'app/Facades/Audit.php' => "<?php\n\nnamespace App\\Facades;\n\nuse Illuminate\\Support\\Facades\\Facade;\n\nclass Audit extends Facade\n{\n    protected static function getFacadeAccessor()\n    {\n        return config('audit.service');\n    }\n}\n",
    ];
}

it('reads what the service container builds for each name the project binds, and what each facade stands for', function (): void {
    $root = temporaryProject(containerProject());

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $container = services()->projectContainerReader()->read(services()->classIndexer()->index($project, $diagnostics->scope('classes')), $project, $diagnostics->scope('container'));

        expect($container)->toBeInstanceOf(ProjectContainer::class)
            ->and(array_combine(
                ['App\Contracts\Gateway', 'ledger', 'billing', 'reports', 'tax', 'payments', 'tax.rates', 'App\Services\Billing', 'App\Services\Ledger', 'audit', 'a', 'unbound'],
                array_map($container->boundTo(...), ['App\Contracts\Gateway', 'ledger', 'billing', 'reports', 'tax', 'payments', 'tax.rates', 'App\Services\Billing', 'App\Services\Ledger', 'audit', 'a', 'unbound']),
            ))->toBe([
                'App\Contracts\Gateway' => ['App\Services\StripeGateway'],
                'ledger' => ['App\Services\Ledger'],
                'billing' => ['App\Services\Billing'],
                'reports' => ['App\Services\Reports', 'App\Services\StripeGateway'],
                'tax' => ['App\Services\Tax'],
                'payments' => ['billing', 'App\Services\Billing'],
                'tax.rates' => ['App\Services\Tax'],
                'App\Services\Billing' => [],
                'App\Services\Ledger' => [],
                'audit' => [],
                'a' => ['App\Services\Ledger'],
                'unbound' => [],
            ])
            ->and(array_map($container->facadeRoot(...), ['App\Facades\Billing', '\App\Facades\Reports', 'App\Facades\Tax', 'App\Facades\Audit', 'Facades\App\Services\Ledger', 'App\Services\Ledger']))->toBe([
                'billing',
                'App\Services\Reports',
                'App\Facades\Tax',
                null,
                'App\Services\Ledger',
                null,
            ])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'container app/Facades/Audit.php:9: Cannot read what the facade App\\Facades\\Audit stands for; its static calls are not followed.',
                "container app/Providers/AppServiceProvider.php:30: Cannot read every class the service container builds for 'audit'; calls on what it builds may not be followed.",
                'container app/Providers/AppServiceProvider.php:41: Cannot read the name this binds in the service container; calls on what it builds are not followed.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads what a closure binds from what it returns before its return type, and binds a closure without a name to its return types as Laravel does', function (): void {
    $root = temporaryProject([
        'app/Providers/BillingServiceProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers;

            use App\Contracts\Exporter;
            use App\Contracts\Gateway;
            use App\Services\CsvReports;
            use App\Services\Ledger;
            use App\Services\Reports;
            use App\Services\StripeGateway;
            use Illuminate\Support\ServiceProvider;

            class BillingServiceProvider extends ServiceProvider
            {
                public function register(): void
                {
                    $this->app->bind(Gateway::class, fn (): Gateway => new StripeGateway());
                    $this->app->bind('ledger', function (): Ledger {
                        return $this->ledger();
                    });
                    $this->app->bind(fn (): Reports|Exporter => new CsvReports());
                    $this->app->singleton('billing', fn (): self => new self($this->app));
                    $this->app->singleton('billing.copy', fn () => new static($this->app));
                    $this->app->bind('ledger.default', fn ($app) => $app['ledger']);
                    $this->app->bind(fn (): \Countable&Ledger => new Ledger());
                    $this->app->bind(fn (): static => new static($this->app));
                }
            }
            PHP,
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $container = services()->projectContainerReader()->read(services()->classIndexer()->index($project, $diagnostics->scope('classes')), $project, $diagnostics->scope('container'));
        $names = ['App\Contracts\Gateway', 'ledger', 'App\Services\Reports', 'App\Contracts\Exporter', 'billing', 'billing.copy', 'ledger.default', 'Countable', 'App\Services\Ledger', 'static'];

        expect(array_combine($names, array_map($container->boundTo(...), $names)))->toBe([
            'App\Contracts\Gateway' => ['App\Services\StripeGateway'],
            'ledger' => ['App\Services\Ledger'],
            'App\Services\Reports' => ['App\Services\CsvReports'],
            'App\Contracts\Exporter' => ['App\Services\CsvReports'],
            'billing' => ['App\Providers\BillingServiceProvider'],
            'billing.copy' => ['App\Providers\BillingServiceProvider'],
            'ledger.default' => ['ledger', 'App\Services\Ledger'],
            'Countable' => [],
            'App\Services\Ledger' => [],
            'static' => [],
        ])->and(describeDiagnostics($diagnostics->all()))->toBe([
            'container app/Providers/BillingServiceProvider.php:25: Cannot read the name this binds in the service container; calls on what it builds are not followed.',
            'container app/Providers/BillingServiceProvider.php:26: Cannot read the name this binds in the service container; calls on what it builds are not followed.',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads the bindings a provider lists through a constant of its own, and a class listed alone in $singletons as bound to itself', function (): void {
    $root = temporaryProject([
        'app/Providers/BillingServiceProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers;

            use App\Contracts\Gateway;
            use App\Services\Ledger;
            use App\Services\Reports;
            use App\Services\StripeGateway;
            use Illuminate\Support\ServiceProvider;

            class BillingServiceProvider extends ServiceProvider
            {
                private const BINDINGS = [Gateway::class => StripeGateway::class];

                public $bindings = self::BINDINGS;

                public $singletons = [Ledger::class, 'reports' => Reports::class];
            }
            PHP,
        'app/Providers/ModuleServiceProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers;

            use Illuminate\Support\ServiceProvider;

            class ModuleServiceProvider extends ServiceProvider
            {
                public $bindings = \App\Modules\Registry::BINDINGS;

                public $singletons = null;
            }
            PHP,
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $container = services()->projectContainerReader()->read(services()->classIndexer()->index($project, $diagnostics->scope('classes')), $project, $diagnostics->scope('container'));

        expect(array_map($container->boundTo(...), ['App\Contracts\Gateway', 'reports', 'App\Services\Ledger']))->toBe([['App\Services\StripeGateway'], ['App\Services\Reports'], []])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'container app/Providers/ModuleServiceProvider.php:9: Cannot read what $bindings lists; calls on what it binds are not followed.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads a binding in a loop over a known array once for each entry, and notes what it cannot read once for each place', function (): void {
    $root = temporaryProject([
        'app/Providers/RepositoryServiceProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers;

            use App\Contracts\PostRepository;
            use App\Contracts\UserRepository;
            use App\Repositories\EloquentPostRepository;
            use App\Repositories\EloquentUserRepository;
            use App\Services\Ledger;
            use App\Services\PaddleGateway;
            use App\Services\StripeGateway;
            use Illuminate\Support\ServiceProvider;

            class RepositoryServiceProvider extends ServiceProvider
            {
                private const GATEWAYS = ['stripe' => StripeGateway::class, 'paddle' => PaddleGateway::class];

                protected array $repositories = [
                    PostRepository::class => EloquentPostRepository::class,
                    UserRepository::class => EloquentUserRepository::class,
                ];

                public function register(): void
                {
                    foreach ($this->repositories as $interface => $implementation) {
                        $this->app->singleton($interface, $implementation);
                    }

                    foreach (self::GATEWAYS as $name => $gateway) {
                        $this->app->bind('gateway.' . $name, fn () => new $gateway());
                    }

                    foreach (['reports', 'exports'] as $name) {
                        foreach ([Ledger::class] as $class) {
                            $this->app->bind($name . '.ledger', $class);
                        }
                    }

                    foreach ([] as $name => $class) {
                        $this->app->bind($name, $class);
                    }

                    foreach (config('app.modules') as $name => $class) {
                        $this->app->bind($name, $class);
                    }

                    foreach (['audit' => 'audit.factory', 'tax' => 'tax.factory'] as $name => $factory) {
                        $this->app->bind($name, fn () => app($factory)->make());
                    }
                }
            }
            PHP,
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $container = services()->projectContainerReader()->read(services()->classIndexer()->index($project, $diagnostics->scope('classes')), $project, $diagnostics->scope('container'));
        $names = ['App\Contracts\PostRepository', 'App\Contracts\UserRepository', 'gateway.stripe', 'gateway.paddle', 'reports.ledger', 'exports.ledger', 'audit', 'tax'];

        expect(array_combine($names, array_map($container->boundTo(...), $names)))->toBe([
            'App\Contracts\PostRepository' => ['App\Repositories\EloquentPostRepository'],
            'App\Contracts\UserRepository' => ['App\Repositories\EloquentUserRepository'],
            'gateway.stripe' => ['App\Services\StripeGateway'],
            'gateway.paddle' => ['App\Services\PaddleGateway'],
            'reports.ledger' => ['App\Services\Ledger'],
            'exports.ledger' => ['App\Services\Ledger'],
            'audit' => [],
            'tax' => [],
        ])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'container app/Providers/RepositoryServiceProvider.php:44: Cannot read the name this binds in the service container; calls on what it builds are not followed.',
                "container app/Providers/RepositoryServiceProvider.php:48: Cannot read every class the service container builds for 'audit' and 'tax'; calls on what it builds may not be followed.",
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('reads the bindings of the traits a class uses, self and static there being the class', function (): void {
    $root = temporaryProject([
        'app/Providers/Concerns/BindsBilling.php' => <<<'PHP'
            <?php

            namespace App\Providers\Concerns;

            trait BindsBilling
            {
                public $singletons = ['ledger' => \App\Services\Ledger::class];

                public function registerBilling(): void
                {
                    $this->app->bind('billing', fn () => new static($this->app));
                }
            }
            PHP,
        'app/Providers/Concerns/Unused.php' => "<?php\n\nnamespace App\\Providers\\Concerns;\n\ntrait Unused\n{\n    public function register(): void\n    {\n        \$this->app->bind('unused', \\App\\Services\\Ledger::class);\n    }\n}\n",
        'app/Providers/AppServiceProvider.php' => "<?php\n\nnamespace App\\Providers;\n\nclass AppServiceProvider extends \\Illuminate\\Support\\ServiceProvider\n{\n    use Concerns\\BindsBilling;\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $container = services()->projectContainerReader()->read(services()->classIndexer()->index($project, $diagnostics->scope('classes')), $project, $diagnostics->scope('container'));

        expect(array_map($container->boundTo(...), ['ledger', 'billing', 'unused']))->toBe([['App\Services\Ledger'], ['App\Providers\AppServiceProvider'], []])
            ->and($diagnostics->all())->toBe([]);
    } finally {
        removeDirectory($root);
    }
});

it('reads what the Bind attributes of an interface or a class build, unless the project binds it otherwise', function (): void {
    $file = static fn(string $declaration): string => "<?php\n\nnamespace App\\Contracts;\n\nuse App\\Services;\nuse Illuminate\\Container\\Attributes\\Bind;\nuse Illuminate\\Container\\Attributes\\BindWhen;\nuse Illuminate\\Container\\Attributes\\Singleton;\n\n{$declaration}\n";
    $root = temporaryProject([
        'app/Contracts/Gateway.php' => $file("#[Bind(Services\\StripeGateway::class)]\n#[Bind(Services\\FakeGateway::class, environments: ['local', 'testing'])]\n#[BindWhen(Services\\SlowGateway::class, static function (): bool {\n    return false;\n})]\ninterface Gateway {}"),
        'app/Contracts/Reports.php' => $file("#[Singleton, Bind(concrete: Services\\CsvReports::class)]\nabstract class Reports {}"),
        'app/Contracts/Ledger.php' => $file("#[Bind(Services\\MemoryLedger::class)]\ninterface Ledger {}"),
        'app/Contracts/Mailer.php' => $file("#[Singleton]\ninterface Mailer {}"),
        'app/Providers/AppServiceProvider.php' => "<?php\n\nnamespace App\\Providers;\n\nclass AppServiceProvider extends \\Illuminate\\Support\\ServiceProvider\n{\n    public \$bindings = [\\App\\Contracts\\Ledger::class => \\App\\Services\\SqlLedger::class];\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $container = services()->projectContainerReader()->read(services()->classIndexer()->index($project, $diagnostics->scope('classes')), $project, $diagnostics->scope('container'));
        $names = ['App\Contracts\Gateway', 'App\Contracts\Reports', 'App\Contracts\Ledger', 'App\Contracts\Mailer'];

        expect(array_combine($names, array_map($container->boundTo(...), $names)))->toBe([
            'App\Contracts\Gateway' => ['App\Services\StripeGateway', 'App\Services\FakeGateway', 'App\Services\SlowGateway'],
            'App\Contracts\Reports' => ['App\Services\CsvReports'],
            'App\Contracts\Ledger' => ['App\Services\SqlLedger'],
            'App\Contracts\Mailer' => [],
        ])->and($diagnostics->all())->toBe([]);
    } finally {
        removeDirectory($root);
    }
});

it('reads the accessor a facade takes from a trait, self and parent there naming the class that uses the trait', function (): void {
    $facade = static fn(string $declaration): string => "<?php\n\nnamespace App\\Facades;\n\n{$declaration}\n";
    $root = temporaryProject([
        'app/Facades/Concerns/NamesItself.php' => "<?php\n\nnamespace App\\Facades\\Concerns;\n\ntrait NamesItself\n{\n    protected static function getFacadeAccessor()\n    {\n        return self::class;\n    }\n}\n",
        'app/Facades/Concerns/NamesParent.php' => "<?php\n\nnamespace App\\Facades\\Concerns;\n\ntrait NamesParent\n{\n    protected static function getFacadeAccessor()\n    {\n        return parent::class;\n    }\n}\n",
        'app/Facades/ServiceFacade.php' => $facade("abstract class ServiceFacade extends \\Illuminate\\Support\\Facades\\Facade\n{\n    use Concerns\\NamesItself;\n}"),
        'app/Facades/Tax.php' => $facade('class Tax extends ServiceFacade {}'),
        'app/Facades/Audit.php' => $facade("class Audit extends ServiceFacade\n{\n    use Concerns\\NamesParent;\n}"),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $container = services()->projectContainerReader()->read(services()->classIndexer()->index($project, $diagnostics->scope('classes')), $project, $diagnostics->scope('container'));

        expect(array_map($container->facadeRoot(...), ['App\Facades\Tax', 'App\Facades\Audit']))->toBe(['App\Facades\ServiceFacade', 'App\Facades\ServiceFacade'])
            ->and($diagnostics->all())->toBe([]);
    } finally {
        removeDirectory($root);
    }
});

it('takes a value that is not an object, given to instance(), for a binding with nothing to follow', function (): void {
    $root = temporaryProject([
        'app/Providers/PathServiceProvider.php' => <<<'PHP'
            <?php

            namespace App\Providers;

            use Illuminate\Support\ServiceProvider;

            class PathServiceProvider extends ServiceProvider
            {
                public function register(): void
                {
                    $this->app->instance('path.storage', '/var/storage');
                    $this->app->instance('path.lang', $this->app->basePath() . '/lang');
                    $this->app->instance('tax.rates', [0.2, 0.1]);
                    $this->app->instance('tax.enabled', true);
                    $this->app->instance('tax.limit', -100);
                    $this->app->instance('tax.service', $this->service);
                }
            }
            PHP,
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $container = services()->projectContainerReader()->read(services()->classIndexer()->index($project, $diagnostics->scope('classes')), $project, $diagnostics->scope('container'));

        expect(array_map($container->boundTo(...), ['path.storage', 'tax.rates']))->toBe([[], []])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                "container app/Providers/PathServiceProvider.php:16: Cannot read every class the service container builds for 'tax.service'; calls on what it builds may not be followed.",
            ]);
    } finally {
        removeDirectory($root);
    }
});
