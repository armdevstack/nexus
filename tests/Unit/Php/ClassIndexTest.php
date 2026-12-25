<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;

/**
 * @param array<string, string> $sources the source of each file under app/, without the opening
 *                                       tag and namespace
 */
function classIndexOf(array $sources): ClassIndex
{
    $files = [];

    foreach ($sources as $name => $source) {
        $files["app/{$name}.php"] = "<?php\n\nnamespace App;\n\n{$source}\n";
    }

    $root = temporaryProject($files);

    try {
        return services()->classIndexer()->index(services()->projectLoader()->load($root), new Diagnostics()->scope('classes'));
    } finally {
        removeDirectory($root);
    }
}

it('finds the declaration of a method that PHP runs, traits included', function (string $method, ?string $expected): void {
    $classes = classIndexOf([
        'Base' => "abstract class Base\n{\n    use Audits;\n\n    public function label() {}\n\n    public function total() {}\n}",
        'Audits' => "trait Audits\n{\n    public function audit() {}\n\n    public function total() {}\n}",
        'Names' => "trait Names\n{\n    use Formats;\n\n    public function label() {}\n\n    public function title() {}\n}",
        'Formats' => "trait Formats\n{\n    public function format() {}\n\n    public function title() {}\n}",
        'Invoice' => "final class Invoice extends Base\n{\n    use Names;\n\n    public function title() {}\n}",
    ]);

    expect($classes->declaringPart('App\Invoice', $method)?->name)->toBe($expected);
})->with([
    'the class\'s own method over its trait\'s' => ['title', 'App\Invoice'],
    'a trait\'s method over the parent\'s' => ['label', 'App\Names'],
    'a method of a trait the trait uses' => ['format', 'App\Formats'],
    'a method of the parent' => ['total', 'App\Base'],
    'a method of a trait the parent uses' => ['audit', 'App\Audits'],
    'a method named in another case, as PHP allows' => ['FORMAT', 'App\Formats'],
    'a method nobody in the project declares' => ['save', null],
]);

it('lists the parents of a class up to the first outside the project, and stops at a cycle', function (): void {
    $classes = classIndexOf([
        'Post' => 'class Post extends Content {}',
        'Content' => 'abstract class Content extends \Illuminate\Database\Eloquent\Model {}',
        'Loop' => 'class Loop extends Knot {}',
        'Knot' => 'class Knot extends Loop {}',
    ]);

    expect($classes->ancestors('App\Post'))->toBe(['App\Content', 'Illuminate\Database\Eloquent\Model'])
        ->and($classes->ancestors('App\Loop'))->toBe(['App\Knot', 'App\Loop'])
        ->and($classes->ancestors('App\Missing'))->toBe([]);
});

it('knows the enums of the project by name, apart from its classes', function (): void {
    $classes = classIndexOf([
        'Status' => "enum Status: string\n{\n    case Draft = 'draft';\n}",
        'Invoice' => 'final class Invoice {}',
    ]);

    expect($classes->isEnum('App\Status'))->toBeTrue()
        ->and($classes->isEnum('\app\STATUS'))->toBeTrue()
        ->and($classes->isEnum('App\Invoice'))->toBeFalse()
        ->and($classes->isEnum('App\Missing'))->toBeFalse()
        ->and($classes->find('App\Status'))->toBeNull()
        ->and($classes->count())->toBe(1);
});

it('knows the interfaces an enum implements, through the interfaces of the project that extend them', function (): void {
    $classes = classIndexOf([
        'Status' => "enum Status: string implements HasLabel\n{\n    case Draft = 'draft';\n}",
        'HasLabel' => 'interface HasLabel extends \Illuminate\Contracts\Database\Eloquent\Castable {}',
        'Plain' => "enum Plain implements Loop\n{\n    case One;\n}",
        'Loop' => 'interface Loop extends Knot {}',
        'Knot' => 'interface Knot extends Loop {}',
    ]);

    expect($classes->enumImplements('App\Status', 'App\HasLabel'))->toBeTrue()
        ->and($classes->enumImplements('\app\STATUS', 'illuminate\contracts\database\eloquent\castable'))->toBeTrue()
        ->and($classes->enumImplements('App\Plain', 'Illuminate\Contracts\Database\Eloquent\Castable'))->toBeFalse()
        ->and($classes->enumImplements('App\Missing', 'App\HasLabel'))->toBeFalse();
});

it('finds the classes and enums behind an interface through the project interfaces that extend it', function (): void {
    $classes = classIndexOf([
        'Gateway' => 'interface Gateway {}',
        'Refunds' => 'interface Refunds extends Gateway, Refunds {}',
        'Stripe' => 'final class Stripe implements Refunds {}',
        'Cash' => "enum Cash implements Gateway\n{\n    case Coins;\n}",
        'Base' => 'abstract class Base implements \Countable {}',
        'Paypal' => 'final class Paypal extends Base {}',
    ]);
    $names = static fn(string $interface): array => array_map(static fn(ClassInfo $class): string => $class->name, $classes->implementations($interface));

    expect($names('App\Gateway'))->toBe(['App\Cash', 'App\Stripe'])
        ->and($names('app\REFUNDS'))->toBe(['App\Stripe'])
        ->and($names('\Countable'))->toBe(['App\Paypal'])
        ->and($classes->implemented('App\Stripe'))->toBe(['App\Refunds', 'App\Gateway'])
        ->and($classes->implemented('App\Paypal'))->toBe(['Countable'])
        ->and($classes->implemented('App\Missing'))->toBe([]);
});

it('lists the declarations a class or enum takes members from, and those that take them from one', function (): void {
    $classes = classIndexOf([
        'Post' => "class Post extends Base implements Publishable\n{\n    use HasSlug;\n}",
        'Base' => "abstract class Base\n{\n    use HasDates;\n}",
        'HasSlug' => 'trait HasSlug {}',
        'HasDates' => 'trait HasDates {}',
        'Publishable' => 'interface Publishable extends Visible {}',
        'Visible' => 'interface Visible {}',
        'Status' => "enum Status implements Visible\n{\n    use HasSlug;\n\n    case Draft;\n}",
    ]);
    $names = static fn(array $declarations): array => array_map(static fn(ClassInfo $declaration): string => $declaration->name, $declarations);

    expect($names($classes->declarationsOf('App\Post')))->toBe(['App\Post', 'App\HasSlug', 'App\Base', 'App\HasDates', 'App\Publishable', 'App\Visible'])
        ->and($names($classes->declarationsOf('app\STATUS')))->toBe(['App\Status', 'App\HasSlug', 'App\Visible'])
        ->and($names($classes->declarationsOf('App\Publishable')))->toBe(['App\Publishable', 'App\Visible'])
        ->and($names($classes->declarationsOf('App\Missing')))->toBe([])
        ->and($names($classes->inheritors('App\HasSlug')))->toBe(['App\Post', 'App\Status'])
        ->and($names($classes->inheritors('App\HasDates')))->toBe(['App\Base', 'App\Post'])
        ->and($names($classes->inheritors('App\Visible')))->toBe(['App\Post', 'App\Status'])
        ->and($names($classes->inheritors('App\Base')))->toBe(['App\Post'])
        ->and($names($classes->inheritors('App\Post')))->toBe([]);
});

it('finds where trait adaptations decide which declaration of a method PHP runs', function (string $method, ?string $expected): void {
    $classes = classIndexOf([
        'Invoice' => "final class Invoice extends Base\n{\n    use Totals, Taxes {\n        Taxes::total insteadof Totals;\n        Totals::total as subtotal;\n        Taxes::rate as protected;\n    }\n\n    public function label() {}\n}",
        'Totals' => "trait Totals\n{\n    public function total() {}\n\n    public function label() {}\n}",
        'Taxes' => "trait Taxes\n{\n    public function total() {}\n\n    public function rate() {}\n\n    abstract public function due();\n}",
        'Base' => "abstract class Base\n{\n    public function due() {}\n}",
    ]);

    expect($classes->adaptingPart('App\Invoice', $method)?->name)->toBe($expected);
})->with([
    'a method an insteadof picks' => ['total', 'App\Invoice'],
    'a name an alias gives' => ['SUBTOTAL', 'App\Invoice'],
    'a method an alias only makes protected' => ['rate', null],
    'a method of the class\'s own body' => ['label', null],
    'a method of the parent' => ['due', null],
]);

it('finds the declaration PHP runs for a method, its name there and the level it was found at', function (string $method, int $from, ?string $expected): void {
    $classes = classIndexOf([
        'Invoice' => "final class Invoice extends Base\n{\n    use Totals, Taxes {\n        Taxes::total insteadof Totals;\n        Totals::total as subtotal;\n    }\n\n    public function label() {}\n}",
        'Totals' => "trait Totals\n{\n    public function total() {}\n\n    public function label() {}\n}",
        'Taxes' => "trait Taxes\n{\n    use Rates;\n\n    public function total() {}\n}",
        'Rates' => "trait Rates\n{\n    public function rate() {}\n}",
        'Base' => "abstract class Base\n{\n    public function label() {}\n\n    public function due() {}\n}",
    ]);
    $composed = $classes->composedMethod('App\Invoice', $method, $from);

    expect($composed === null ? null : "{$composed->part->name}::{$composed->name} at {$composed->depth}")->toBe($expected);
})->with([
    'the class\'s own method' => ['label', 0, 'App\Invoice::label at 0'],
    'the parent\'s, from the parent on' => ['label', 1, 'App\Base::label at 1'],
    'the method an insteadof picks' => ['TOTAL', 0, 'App\Taxes::total at 0'],
    'the method an alias names' => ['subtotal', 0, 'App\Totals::total at 0'],
    'a method of a trait a trait uses' => ['rate', 0, 'App\Rates::rate at 0'],
    'a method of the parent' => ['due', 0, 'App\Base::due at 1'],
    'a method nothing declares' => ['missing', 0, null],
]);

it('tells whether PHP runs the method a declaration gives, under its own name or an alias', function (string $declaration, string $method, bool $expected): void {
    $classes = classIndexOf([
        'Invoice' => "final class Invoice extends Base\n{\n    use Totals, Taxes {\n        Taxes::total insteadof Totals;\n        Totals::total as subtotal;\n    }\n\n    public function label() {}\n}",
        'Totals' => "trait Totals\n{\n    public function total() {}\n\n    public function label() {}\n}",
        'Taxes' => "trait Taxes\n{\n    public function total() {}\n}",
        'Base' => "abstract class Base\n{\n    public function label() {}\n\n    public function due() {}\n}",
    ]);

    expect($classes->runsMethod('App\Invoice', $declaration, $method))->toBe($expected);
})->with([
    'the method an insteadof picks' => ['App\Taxes', 'total', true],
    'the method it leaves out, which an alias names' => ['app\TOTALS', 'TOTAL', true],
    'a method the class overrides' => ['App\Totals', 'label', false],
    'a parent method the class overrides' => ['App\Base', 'label', false],
    'a parent method it inherits' => ['App\Base', 'due', true],
]);

it('passes over an abstract declaration to the one PHP runs', function (): void {
    $classes = classIndexOf([
        'Invoice' => "final class Invoice extends Base\n{\n    use Taxes;\n}",
        'Taxes' => "trait Taxes\n{\n    abstract public function due();\n}",
        'Base' => "abstract class Base\n{\n    public function due() {}\n}",
    ]);

    expect($classes->declaringPart('App\Invoice', 'due')?->name)->toBe('App\Base');
});

it('lists the traits and the interfaces of the project apart from its classes', function (): void {
    $classes = classIndexOf([
        'Post' => 'class Post {}',
        'Searchable' => 'trait Searchable {}',
        'Archives' => 'trait Archives {}',
        'Publishable' => 'interface Publishable {}',
        'HasAuthor' => 'interface HasAuthor {}',
    ]);
    $names = static fn(array $classes): array => array_map(static fn(ClassInfo $class): string => $class->name, $classes);

    expect($names($classes->traits()))->toBe(['App\\Archives', 'App\\Searchable'])
        ->and($names($classes->interfaces()))->toBe(['App\\HasAuthor', 'App\\Publishable'])
        ->and($names($classes->all()))->toBe(['App\\Post']);
});

it('takes a promoted constructor parameter for a property of the class', function (): void {
    $class = classIndexOf(['Post' => "class Post\n{\n    public function __construct(private bool \$full = false, \$plain = null) {}\n}"])->find('App\\Post');

    expect($class?->property('full')?->line)->toBe(7)
        ->and($class?->property('plain'))->toBeNull();
});

it('lists the parts of a class in the order PHP looks a member up', function (): void {
    $classes = classIndexOf([
        'HasTitle' => "trait HasTitle\n{\n    use HasSlug;\n}",
        'HasSlug' => 'trait HasSlug {}',
        'Content' => "class Content\n{\n    use HasSlug;\n}",
        'Post' => "class Post extends Content\n{\n    use HasTitle;\n}",
    ]);

    expect(array_map(static fn(ClassInfo $part): string => $part->name, $classes->parts('App\Post')))
        ->toBe(['App\Post', 'App\HasTitle', 'App\HasSlug', 'App\Content', 'App\HasSlug']);
});

it('tells the class of the lineage whose body or traits hold a part, the one self names in it', function (): void {
    $classes = classIndexOf([
        'Invoice' => "final class Invoice extends Document\n{\n    use Taxes;\n}",
        'Document' => "abstract class Document\n{\n    use Stamps;\n}",
        'Taxes' => "trait Taxes\n{\n    use Rounds;\n}",
        'Rounds' => 'trait Rounds {}',
        'Stamps' => 'trait Stamps {}',
        'Archives' => 'trait Archives {}',
    ]);
    $owner = static fn(string $part): string => $classes->owningClass('App\Invoice', $classes->declaration($part) ?? throw new LogicException("No {$part}"))->name;

    expect(array_map($owner, ['App\Invoice', 'App\Taxes', 'App\Rounds', 'App\Stamps', 'App\Document', 'App\Archives']))
        ->toBe(['App\Invoice', 'App\Invoice', 'App\Invoice', 'App\Document', 'App\Document', 'App\Archives']);
});

it('tells the traits and the parent outside the project a class takes members from', function (array $sources, array $expected): void {
    expect(classIndexOf($sources)->outsideParts('App\Invoice'))->toBe($expected);
})->with([
    'a class whose members are all in the project' => [['Invoice' => "class Invoice extends Document\n{\n    use Taxes;\n}", 'Document' => 'class Document {}', 'Taxes' => 'trait Taxes {}'], []],
    'a trait of a trait and a parent of a parent' => [[
        'Invoice' => "class Invoice extends Document\n{\n    use Taxes;\n}",
        'Document' => "abstract class Document extends \\Spatie\\Projector\n{\n    use \\Laravel\\Cashier\\Billable;\n}",
        'Taxes' => "trait Taxes\n{\n    use \\Brick\\Rounds;\n}",
    ], ['Brick\Rounds', 'Laravel\Cashier\Billable', 'Spatie\Projector']],
    'a class the project does not declare' => [['Document' => 'class Document {}'], []],
]);

it('keeps of a list the methods a class has, its traits and parents included, in order', function (): void {
    $classes = classIndexOf([
        'SendInvoice' => "class SendInvoice extends Job\n{\n    use Retries;\n\n    public function handle() {}\n}",
        'Job' => "abstract class Job\n{\n    public function failed() {}\n\n    abstract public function middleware();\n}",
        'Retries' => "trait Retries\n{\n    public function backoff() {}\n}",
    ]);

    expect($classes->availableMethods('App\SendInvoice', ['handle', 'middleware', 'failed', 'backoff', 'tries']))->toBe(['handle', 'failed', 'backoff']);
});

it('lists the public methods a class has, as PHP composes them from its traits and parents and their adaptations make them', function (): void {
    $classes = classIndexOf([
        'Alert' => "final class Alert extends Base\n{\n    use Formats {\n        Formats::label as protected;\n        Formats::title as heading;\n        Formats::summary as private excerpt;\n        Formats::escape as public;\n    }\n\n    public function render() {}\n\n    protected function classes() {}\n\n    private function shown() {}\n}",
        'Formats' => "trait Formats\n{\n    public function label() {}\n\n    public function title() {}\n\n    public function summary() {}\n\n    protected function escape() {}\n\n    abstract public function icon();\n}",
        'Base' => "abstract class Base\n{\n    public function __construct() {}\n\n    public function render() {}\n\n    public function shown() {}\n\n    private function cached() {}\n}",
    ]);

    expect($classes->publicMethods('App\Alert'))->toBe(['render', 'heading', 'title', 'summary', 'escape', '__construct']);
});

it('lists the methods a call on an object of a class may run: its public ones that are not static', function (): void {
    $classes = classIndexOf([
        'Post' => "final class Post extends Base\n{\n    use Links;\n\n    public function title() {}\n\n    public static function published() {}\n\n    protected function draft() {}\n}",
        'Links' => "trait Links\n{\n    public function url() {}\n\n    public static function route() {}\n}",
        'Base' => "abstract class Base\n{\n    public function save() {}\n\n    public static function find() {}\n}",
    ]);

    expect($classes->objectMethods('App\Post'))->toBe(['title', 'url', 'save']);
});

it('lists the methods a call on the class itself may run: its own and its traits\' whatever their visibility, its parents\' unless private', function (): void {
    $classes = classIndexOf([
        'Counter' => "final class Counter extends Base\n{\n    use Counts {\n        Counts::step as protected next;\n    }\n\n    public function render() {}\n\n    private function total() {}\n}",
        'Counts' => "trait Counts\n{\n    public function step() {}\n\n    abstract protected function limit();\n}",
        'Base' => "abstract class Base\n{\n    abstract public function mount();\n\n    protected function reset() {}\n\n    private function cached() {}\n}",
    ]);

    expect($classes->methodsOf('App\Counter'))->toBe(['render', 'total', 'next', 'step', 'reset']);
});
