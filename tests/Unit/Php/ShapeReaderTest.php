<?php

declare(strict_types=1);

use Nexus\Php\ClassDifference;
use Nexus\Php\PhpFileParser;
use Nexus\Php\ShapeReader;

function invoiceSource(string $imports = 'use App\Models\Model;', string $body = ''): string
{
    return <<<PHP
        <?php

        namespace App;

        {$imports}

        class Invoice extends Model
        {
            protected \$casts = ['total' => 'integer'];

            protected \$table = 'invoices';

            public function total(): int
            {
                return \$this->total;
            }

            public function lines()
            {
                return \$this->hasMany(Line::class);
            }
        {$body}
        }
        PHP;
}

/**
 * @return string|null how App\Invoice differs from the first source in the second
 */
function invoiceDifference(string $before, string $after): ?string
{
    $reader = new ShapeReader(new PhpFileParser());
    $difference = $reader->read($after)?->class('App\Invoice')?->differenceFrom($reader->read($before)?->class('App\Invoice'));

    return $difference instanceof ClassDifference
        ? 'methods [' . implode(', ', $difference->methods) . ']' . ($difference->body ? ' and body' : '')
        : null;
}

it('sees the same class through comments, layout and the order of methods', function (): void {
    $after = <<<'PHP'
        <?php
        namespace App;
        use App\Models\Model;

        /** An invoice. */
        class Invoice extends Model
        {
            protected $casts = [
                'total' => 'integer',
            ];
            protected $table = 'invoices'; // where invoices live

            public function lines() { return $this->hasMany(Line::class); }

            /**
             * @return int the total
             */
            public function total(): int
            {
                return $this->total;
            }
        }
        PHP;

    expect(invoiceDifference(invoiceSource(), $after))->toBeNull();
});

it('sees the same class when a comment closes a block in it', function (string $after): void {
    expect(invoiceDifference(invoiceSource(), $after))->toBeNull();
})->with([
    'the class body' => invoiceSource(body: "\n    // Credit notes are invoices too.\n"),
    'a method' => str_replace('return $this->total;', "return \$this->total;\n\n        // Rounded by the caller.", invoiceSource()),
]);

it('sees the same code outside classes when a comment closes a block in it', function (): void {
    $reader = new ShapeReader(new PhpFileParser());

    expect($reader->read("<?php\n\nfunction total(): int\n{\n    return 1;\n\n    // Rounded by the caller.\n}\n")?->outside)
        ->toBe($reader->read("<?php\n\nfunction total(): int\n{\n    return 1;\n}\n")?->outside);
});

it('names the methods that changed or are new, and says when the body changed', function (string $after, string $difference): void {
    expect(invoiceDifference(invoiceSource(), $after))->toBe($difference);
})->with([
    'a method changed' => [str_replace('return $this->total;', 'return $this->total * 100;', invoiceSource()), 'methods [total]'],
    'a method added' => [invoiceSource(body: 'public function paid(): bool { return true; }'), 'methods [paid]'],
    'a method removed' => [str_replace("public function lines()\n    {\n        return \$this->hasMany(Line::class);\n    }", '', invoiceSource()), 'methods [] and body'],
    'a property changed' => [str_replace("'integer'", "'float'", invoiceSource()), 'methods [] and body'],
    'the order of properties, which json_encode() follows' => [
        str_replace("protected \$casts = ['total' => 'integer'];\n\n    protected \$table = 'invoices';", "protected \$table = 'invoices';\n\n    protected \$casts = ['total' => 'integer'];", invoiceSource()),
        'methods [] and body',
    ],
    'an import that changes the parent' => [invoiceSource('use Illuminate\Database\Eloquent\Model;'), 'methods [] and body'],
    'an import that changes a name in a method' => [invoiceSource("use App\\Models\\Model;\nuse App\\Billing\\Line;"), 'methods [lines]'],
]);

it('sees nothing in an unused import, and treats a class that is new as wholly changed', function (): void {
    $reader = new ShapeReader(new PhpFileParser());

    expect(invoiceDifference(invoiceSource(), invoiceSource("use App\\Models\\Model;\nuse App\\Unused;")))->toBeNull()
        ->and($reader->read(invoiceSource("use App\\Models\\Model;\nuse App\\Unused;"))?->outside)->toBe($reader->read(invoiceSource())?->outside)
        ->and(invoiceDifference('<?php', invoiceSource()))->toBe('methods [total, lines] and body');
});

it('keeps the code outside classes apart, and reads nothing from source that does not parse', function (): void {
    $reader = new ShapeReader(new PhpFileParser());
    $helpers = "<?php\n\nfunction money(int \$cents): string\n{\n    return number_format(\$cents / 100, 2);\n}\n";

    expect($reader->read($helpers)?->classes)->toBe([])
        ->and($reader->read($helpers)?->outside)->not->toBe($reader->read(str_replace('2)', '3)', $helpers))?->outside)
        ->and($reader->read('<?php class {'))->toBeNull();
});

it('sees the same class when its constants or traits change order', function (): void {
    $before = invoiceSource(body: "use HasLines;\n\n    use HasTotal;\n\n    const PAID = 'paid';\n\n    const OPEN = 'open';");
    $after = invoiceSource(body: "const OPEN = 'open';\n\n    use HasTotal;\n\n    const PAID = 'paid';\n\n    use HasLines;");

    expect(invoiceDifference($before, $after))->toBeNull();
});

it('reads traits, interfaces and enums as it reads classes, keeping the order of enum cases', function (): void {
    $reader = new ShapeReader(new PhpFileParser());
    $source = static fn(string $members): string => "<?php\n\nnamespace App;\n\nenum Status: string implements Contracts\\Labelled\n{\n    use Concerns\\Labels;\n\n{$members}\n}\n\ntrait Shared {}\n\ninterface Billed {}\n";
    $status = static fn(string $before, string $after): ?ClassDifference => $reader->read($after)?->class('App\Status')?->differenceFrom($reader->read($before)?->class('App\Status'));
    $cases = "    case Open = 'open';\n    case Paid = 'paid';\n    const DEFAULT = self::Open;\n    const LAST = self::Paid;";

    expect(array_keys($reader->read($source($cases))->classes ?? []))->toBe(['app\status', 'app\shared', 'app\billed'])
        ->and($status($source($cases), $source("    case Paid = 'paid';\n    case Open = 'open';\n    const DEFAULT = self::Open;\n    const LAST = self::Paid;"))?->body)->toBeTrue()
        ->and($status($source($cases), $source("    const LAST = self::Paid;\n    case Open = 'open';\n    case Paid = 'paid';\n    const DEFAULT = self::Open;")))->toBeNull()
        ->and($status($source($cases), $source($cases . "\n    public function label() {}"))?->methods)->toBe(['label']);
});
