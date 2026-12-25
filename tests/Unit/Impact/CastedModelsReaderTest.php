<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\Node;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\Affected;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\CodeChange;

/**
 * @return array<string, string> a shop whose orders cast to an enum and a cast class, whose
 *                               invoices cast to something Nexus cannot read, and whose tags
 *                               cast nothing
 */
function castShop(): array
{
    $model = static fn(string $name, string $body): string => "<?php\n\nnamespace App\\Models;\n\nuse App\\Casts\\Money;\nuse App\\Enums\\Status;\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass {$name} extends Model\n{\n{$body}\n}\n";
    $cast = '$model, string $key, mixed $value, array $attributes';

    return [
        'app/Models/Order.php' => $model('Order', "    protected \$casts = ['status' => Status::class, 'total' => Money::class, 'paid' => Status::class];"),
        'app/Models/Invoice.php' => $model('Invoice', "    protected function casts(): array\n    {\n        return ['status' => \$this->statusCast()];\n    }"),
        'app/Models/Tag.php' => $model('Tag', '    public $timestamps = false;'),
        'app/Enums/Status.php' => "<?php\n\nnamespace App\\Enums;\n\nenum Status: string\n{\n    case Open = 'open';\n}\n",
        'app/Casts/BaseCast.php' => "<?php\n\nnamespace App\\Casts;\n\nuse Illuminate\\Contracts\\Database\\Eloquent\\CastsAttributes;\n\nabstract class BaseCast implements CastsAttributes\n{\n    public function get({$cast}) {}\n\n    public function set({$cast}) {}\n}\n",
        'app/Casts/Money.php' => "<?php\n\nnamespace App\\Casts;\n\nfinal class Money extends BaseCast\n{\n    public function get({$cast}) {}\n}\n",
        'app/Support/Formatter.php' => "<?php\n\nnamespace App\\Support;\n\nfinal class Formatter\n{\n    public function format() {}\n}\n",
    ];
}

it('reads which models cast to each enum and cast class, and notes those whose casts it cannot all read', function (): void {
    $root = temporaryProject(castShop());

    try {
        $context = collectIn($root, modelCollector());
        $diagnostics = new Diagnostics();
        $casted = services()->castedModelsReader()->read($context->graph, $context->classes, $context->project, $diagnostics->scope('casts'));
        $labels = static fn(array $models): array => array_map(static fn(Node $model): string => $model->label, $models);

        expect(array_map($labels, $casted->byClass))->toBe(['App\Enums\Status' => ['App\Models\Order'], 'App\Casts\Money' => ['App\Models\Order']])
            ->and($labels($casted->unread))->toBe(['App\Models\Invoice'])
            ->and($casted->castable)->toBe(['App\Casts\Money', 'App\Enums\Status'])
            ->and(describeDiagnostics($diagnostics->all()))->toBe([
                'casts app/Models/Invoice.php:13: Cannot read the cast App\Models\Invoice gives status: Nexus reads a string, a class or an array of those. A change in any enum or cast class of the project counts as reaching App\Models\Invoice.',
            ]);
    } finally {
        removeDirectory($root);
    }
});

it('follows a change in an enum or a cast class to the models that cast to it, and to those whose casts it cannot read', function (string $class, ?string $method, array $expected): void {
    $root = temporaryProject(castShop());

    try {
        $context = collectIn($root, modelCollector());
        $location = new SourceLocation('app/Changed.php', 9);
        $affected = services()->propagator()->propagate(
            new ChangeSet([$method === null ? CodeChange::inBody($class, $location) : CodeChange::inMethod($class, $method, $location)]),
            $context->graph,
            $context->classes,
            projectFacts($context->graph, $context->classes, $context->project),
        );

        expect(array_map(static fn(Affected $affected): string => "{$affected->node->id} ({$affected->confidence->value})", $affected))->toBe($expected);
    } finally {
        removeDirectory($root);
    }
})->with([
    'an enum' => ['App\Enums\Status', null, ['model:App\Models\Invoice (inferred)', 'model:App\Models\Order (inferred)']],
    'a method a cast class inherits' => ['App\Casts\BaseCast', 'set', ['model:App\Models\Invoice (inferred)', 'model:App\Models\Order (inferred)']],
    'a method every cast class overrides' => ['App\Casts\BaseCast', 'get', []],
    'a class no cast can name' => ['App\Support\Formatter', 'format', []],
]);
