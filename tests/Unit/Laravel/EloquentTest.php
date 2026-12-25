<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\Eloquent;
use Nexus\Php\ClassIndex;

/**
 * @param array<string, string> $sources the source of each file under app/Models, without the
 *                                       opening tag, namespace and imports
 */
function withModels(array $sources, Closure $read): mixed
{
    $files = [];

    foreach ($sources as $name => $source) {
        $files["app/Models/{$name}.php"] = "<?php\n\nnamespace App\\Models;\n\n"
            . "use Illuminate\\Database\\Eloquent\\Attributes\\Table;\nuse Illuminate\\Database\\Eloquent\\Model;\n\n{$source}\n";
    }

    $root = temporaryProject($files);

    try {
        $classes = services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'));

        return $read(services()->eloquent(), $classes);
    } finally {
        removeDirectory($root);
    }
}

it('weighs a #[Table] attribute against $table as Laravel does', function (array $sources, string $expected): void {
    $mapping = withModels($sources, static function (Eloquent $eloquent, ClassIndex $classes): string {
        $mapping = $eloquent->table($classes, 'App\Models\Invoice');

        return "{$mapping->table} ({$mapping->confidence->value}) at {$mapping->evidence}";
    });

    expect($mapping)->toBe($expected);
})->with([
    'the model\'s own attribute' => [
        ['Invoice' => "#[Table('billing_invoices')]\nclass Invoice extends Model {}"],
        'billing_invoices (certain) at app/Models/Invoice.php:8',
    ],
    'the model\'s own attribute over an inherited $table' => [
        [
            'Base' => "abstract class Base extends Model\n{\n    protected \$table = 'base';\n}",
            'Invoice' => "#[Table(name: 'billing_invoices')]\nclass Invoice extends Base {}",
        ],
        'billing_invoices (certain) at app/Models/Invoice.php:8',
    ],
    'the model\'s own $table over its own attribute' => [
        ['Invoice' => "#[Table('billing_invoices')]\nclass Invoice extends Model\n{\n    protected \$table = 'invoices_v2';\n}"],
        'invoices_v2 (certain) at app/Models/Invoice.php:11',
    ],
    'an inherited $table over an inherited attribute' => [
        [
            'Root' => "abstract class Root extends Model\n{\n    protected \$table = 'root';\n}",
            'Base' => "#[Table('base')]\nabstract class Base extends Root {}",
            'Invoice' => 'class Invoice extends Base {}',
        ],
        'root (certain) at app/Models/Root.php:10',
    ],
    'a parent\'s attribute' => [
        [
            'Base' => "#[Table('base')]\nabstract class Base extends Model {}",
            'Invoice' => 'class Invoice extends Base {}',
        ],
        'base (certain) at app/Models/Base.php:8',
    ],
    'the attribute of a trait' => [
        [
            'Billed' => "#[Table('billing_' . self::SUFFIX)]\ntrait Billed\n{\n    public const string SUFFIX = 'invoices';\n}",
            'Invoice' => "class Invoice extends Model\n{\n    use Billed;\n}",
        ],
        'billing_invoices (certain) at app/Models/Billed.php:8',
    ],
    'an attribute without a name' => [
        ['Invoice' => "#[Table(key: 'uuid')]\nclass Invoice extends Model {}"],
        'invoices (inferred) at app/Models/Invoice.php:8',
    ],
]);

it('doubts a #[Table] name it cannot read', function (): void {
    $mapping = withModels(
        ['Invoice' => "#[Table(Tables::INVOICES)]\nclass Invoice extends Model {}"],
        static fn(Eloquent $eloquent, ClassIndex $classes) => $eloquent->table($classes, 'App\Models\Invoice'),
    );

    expect([$mapping->table, $mapping->confidence->value, $mapping->doubt?->reason])->toBe([
        'invoices',
        'inferred',
        'Model App\Models\Invoice takes its table from a #[Table] attribute whose name cannot be read from the source; '
            . 'Nexus assumes the table invoices, the name Laravel derives from the class.',
    ]);
});

it('takes the key of a #[Table] attribute unless the model declares another', function (): void {
    $keys = withModels([
        'Invoice' => "#[Table(key: 'uuid')]\nclass Invoice extends Model {}",
        'Order' => "#[Table(key: 'uuid')]\nclass Order extends Model\n{\n    protected \$primaryKey = 'order_number';\n}",
        'Receipt' => "#[Table(key: false)]\nclass Receipt extends Model {}",
    ], static fn(Eloquent $eloquent, ClassIndex $classes): array => [
        $eloquent->keyName($classes, 'App\Models\Invoice'),
        $eloquent->keyName($classes, 'App\Models\Order'),
        $eloquent->keyName($classes, 'App\Models\Receipt'),
        $eloquent->foreignKey($classes, 'App\Models\Invoice'),
    ]);

    expect($keys)->toBe(['uuid', 'order_number', 'id', 'invoice_uuid']);
});

it('says why getKeyName() may give another key than the one it reads', function (): void {
    $doubts = withModels([
        'Invoice' => "#[Table(key: 'uuid')]\nclass Invoice extends Model {}",
        'Order' => "class Order extends Model\n{\n    protected \$primaryKey = Keys::ORDER;\n}",
        'Receipt' => "#[Table(key: false)]\nclass Receipt extends Model {}",
        'Refund' => "#[Table(key: Keys::REFUND)]\nclass Refund extends Model {}",
        'Payment' => "class Payment extends Model\n{\n    use HasCode;\n}",
        'HasCode' => "trait HasCode\n{\n    public function getKeyName()\n    {\n        return 'code';\n    }\n}",
    ], static fn(Eloquent $eloquent, ClassIndex $classes): array => array_map(
        static fn(string $model): ?string => $eloquent->keyNameDoubt($classes, "App\\Models\\{$model}")?->reason,
        ['Invoice', 'Order', 'Receipt', 'Refund', 'Payment'],
    ));

    expect($doubts)->toBe([
        null,
        'Nexus cannot tell the $primaryKey of App\Models\Order: the source does not spell out its value as a string.',
        'App\Models\Receipt has no key: its #[Table] gives it none.',
        'Nexus cannot tell the key the #[Table] of App\Models\Refund gives it: the source does not spell it out as a string.',
        'App\Models\HasCode::getKeyName() gives App\Models\Payment its key, which Nexus does not run.',
    ]);
});

it('reads the key type of a model as Laravel does', function (): void {
    $types = withModels([
        'Invoice' => 'class Invoice extends Model {}',
        'Order' => "class Order extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasUuids;\n}",
        'Receipt' => "class Receipt extends Model\n{\n    protected \$keyType = 'string';\n}",
        'Refund' => "#[Table(keyType: 'string')]\nclass Refund extends Model {}",
        'GeneratesUlids' => "trait GeneratesUlids\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasUlids;\n}",
        'Base' => "abstract class Base extends Model\n{\n    use GeneratesUlids;\n}",
        'Shipment' => 'class Shipment extends Base {}',
        'Coupon' => "class Coupon extends Model\n{\n    use \\Illuminate\\Database\\Eloquent\\Concerns\\HasUuids;\n\n"
            . "    public function uniqueIds(): array\n    {\n        return ['code'];\n    }\n}",
    ], static fn(Eloquent $eloquent, ClassIndex $classes): array => [
        ...array_map(
            static fn(string $model): string => $eloquent->keyType($classes, "App\\Models\\{$model}"),
            ['Invoice', 'Order', 'Receipt', 'Refund', 'Shipment', 'Coupon'],
        ),
        $eloquent->hasUlids($classes, 'App\Models\Shipment'),
        $eloquent->hasUlids($classes, 'App\Models\Order'),
    ]);

    expect($types)->toBe(['int', 'string', 'string', 'string', 'string', 'int', true, false]);
});

it('reads the connection a model queries as Laravel does', function (array $sources, ?string $name, bool $doubted): void {
    $connection = readModelConnection($sources);

    expect([$connection->name, $connection->doubt !== null])->toBe([$name, $doubted]);
})->with('model connections');

it('says why it doubts the connection of a model', function (array $sources, string $expected): void {
    $doubt = readModelConnection($sources)->doubt;

    expect("{$doubt?->location}: {$doubt?->reason}")->toBe($expected);
})->with([
    'a $connection Nexus does not read' => [
        ['Post' => "class Post extends Model\n{\n    protected \$connection = PHP_INT_SIZE > 4 ? 'main' : 'legacy';\n}"],
        'app/Models/Post.php:12: Model App\Models\Post sets $connection to a value that cannot be read from the source.',
    ],
    'a #[Connection] Nexus does not read' => [
        ['Post' => "#[\\Illuminate\\Database\\Eloquent\\Attributes\\Connection(PHP_INT_SIZE > 4 ? 'main' : 'legacy')]\nclass Post extends Model {}"],
        'app/Models/Post.php:10: Model App\Models\Post takes its connection from a #[Connection] attribute whose name cannot be read from the source.',
    ],
    'getConnectionName() of the model' => [
        ['Post' => "class Post extends Model\n{\n    public function getConnectionName(): string\n    {\n        return 'reporting';\n    }\n}"],
        'app/Models/Post.php:12: The getConnectionName() of App\Models\Post, which Nexus does not run, names its connection.',
    ],
]);
