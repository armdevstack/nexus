<?php

declare(strict_types=1);

use Nexus\Laravel\ClassRoles;

it('tells a class that dispatches itself as an event from one that runs as a job', function (): void {
    $classes = appClasses([
        'Jobs/SendInvoice.php' => "class SendInvoice\n{\n    use \\Illuminate\\Foundation\\Bus\\Dispatchable;\n\n    public function handle() {}\n}",
        'Events/BaseEvent.php' => "abstract class BaseEvent\n{\n    use \\Illuminate\\Foundation\\Events\\Dispatchable;\n}",
        'Events/InvoicePaid.php' => 'class InvoicePaid extends BaseEvent {}',
    ]);

    expect(services()->classRoles()->dispatchesItselfAsEvent('App\Jobs\SendInvoice', $classes))->toBeFalse()
        ->and(services()->classRoles()->dispatchesItselfAsEvent('App\Events\InvoicePaid', $classes))->toBeTrue()
        ->and(services()->classRoles()->dispatchesItselfAsEvent('Illuminate\Auth\Events\Registered', $classes))->toBeTrue();
});

it('tells the classes Laravel runs as jobs', function (string $code, bool $isJob): void {
    $classes = appClasses(['Jobs/SettlePayment.php' => $code]);

    expect(services()->classRoles()->isJob('App\Jobs\SettlePayment', $classes))->toBe($isJob);
})->with([
    'a queued class' => ["class SettlePayment implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle() {}\n}", true],
    'a class the bus dispatches' => ["class SettlePayment\n{\n    use \\Illuminate\\Foundation\\Bus\\Dispatchable;\n\n    public function __invoke() {}\n}", true],
    'a queueable class' => ["class SettlePayment\n{\n    use \\Illuminate\\Foundation\\Queue\\Queueable;\n\n    public function handle() {}\n}", true],
    'a queued class without a method to run' => ["class SettlePayment implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n}", false],
    'an abstract job' => ["abstract class SettlePayment implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle() {}\n}", false],
    'a queued mail' => ["class SettlePayment extends \\Illuminate\\Mail\\Mailable implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle() {}\n}", false],
    'a queued notification' => ["class SettlePayment extends \\Illuminate\\Notifications\\Notification implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle() {}\n}", false],
    'a plain class' => ["class SettlePayment\n{\n    public function handle() {}\n}", false],
]);

it('tells a mail, a notification, a queued class and an event it broadcasts, by what they extend and implement', function (): void {
    $classes = appClasses([
        'Mail/InvoiceMail.php' => 'class InvoiceMail extends \\Illuminate\\Mail\\Mailable {}',
        'Notifications/InvoiceDue.php' => 'class InvoiceDue extends \\Illuminate\\Notifications\\Notification {}',
        'Notifications/ResetPasswordNotification.php' => 'class ResetPasswordNotification extends \\Illuminate\\Auth\\Notifications\\ResetPassword {}',
        'Jobs/PruneInvoices.php' => 'abstract class PruneInvoices implements \\Illuminate\\Contracts\\Queue\\ShouldQueueAfterCommit {}',
        'Events/InvoicePaid.php' => 'class InvoicePaid implements \\Illuminate\\Contracts\\Broadcasting\\ShouldBroadcastNow {}',
    ]);
    $roles = services()->classRoles();
    $of = static fn(string $class): array => array_keys(array_filter([
        'mail' => $roles->isMail($class, $classes),
        'notification' => $roles->isNotification($class, $classes),
        'queued' => $roles->isQueued($class, $classes),
        'broadcast' => $roles->isBroadcast($class, $classes),
        'queued work' => $roles->isQueuedWork($class, $classes),
        'job' => $roles->isJob($class, $classes),
    ]));

    expect($of('App\Mail\InvoiceMail'))->toBe(['mail', 'queued work'])
        ->and($of('App\Notifications\InvoiceDue'))->toBe(['notification', 'queued work'])
        ->and($of('App\Notifications\ResetPasswordNotification'))->toBe(['notification', 'queued work'])
        ->and($of('App\Jobs\PruneInvoices'))->toBe(['queued', 'queued work'])
        ->and($of('App\Events\InvoicePaid'))->toBe(['broadcast', 'queued work'])
        ->and($roles->frameworkNotification('App\Notifications\ResetPasswordNotification', $classes))->toBe(ClassRoles::RESET_PASSWORD)
        ->and($roles->frameworkNotification('App\Notifications\InvoiceDue', $classes))->toBeNull();
});

it('tells the classes Blade renders as components, by the class they extend', function (string $class, bool $expected): void {
    $classes = appClasses([
        'View/Components/Alert.php' => 'class Alert extends \Illuminate\View\Component {}',
        'View/Components/Card.php' => 'abstract class Card extends \Illuminate\View\Component {}',
        'View/Components/PostCard.php' => 'class PostCard extends Card {}',
        'View/Components/Badge.php' => 'class Badge {}',
    ]);

    expect(services()->classRoles()->isBladeComponent($class, $classes))->toBe($expected);
})->with([
    'a class that extends Component' => ['App\View\Components\Alert', true],
    'one that extends it through a parent of the project' => ['App\View\Components\PostCard', true],
    'an abstract component' => ['App\View\Components\Card', false],
    'a class that extends nothing' => ['App\View\Components\Badge', false],
    'a class the project does not declare' => ['App\View\Components\Missing', false],
]);

it('tells the classes Livewire renders as components, by the class they extend', function (string $class, bool $expected): void {
    $classes = appClasses([
        'Livewire/Counter.php' => 'class Counter extends \Livewire\Component {}',
        'Livewire/Table.php' => 'abstract class Table extends \Livewire\Component {}',
        'Livewire/PostTable.php' => 'class PostTable extends Table {}',
        'View/Components/Alert.php' => 'class Alert extends \Illuminate\View\Component {}',
    ]);

    expect(services()->classRoles()->isLivewireComponent($class, $classes))->toBe($expected);
})->with([
    'a class that extends Component' => ['App\Livewire\Counter', true],
    'one that extends it through a parent of the project' => ['App\Livewire\PostTable', true],
    'an abstract component' => ['App\Livewire\Table', false],
    'a Blade component' => ['App\View\Components\Alert', false],
    'a class the project does not declare' => ['App\Livewire\Missing', false],
]);

it('tells the classes Laravel turns into JSON as resources, the collections and the JSON:API resources among them', function (string $class, array $expected): void {
    $classes = appClasses([
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/BaseResource.php' => 'abstract class BaseResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/TagResource.php' => 'class TagResource extends BaseResource {}',
        'Http/Resources/PostCollection.php' => 'class PostCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
        'Http/Resources/AuthorResource.php' => 'class AuthorResource extends \Illuminate\Http\Resources\JsonApi\JsonApiResource {}',
        'Http/Resources/Summary.php' => 'class Summary {}',
    ]);
    $roles = services()->classRoles();

    expect([$roles->isJsonResource($class, $classes), $roles->isResourceCollection($class, $classes), $roles->isJsonApiResource($class, $classes)])->toBe($expected);
})->with([
    'a resource' => ['App\Http\Resources\PostResource', [true, false, false]],
    'one through a parent of the project' => ['App\Http\Resources\TagResource', [true, false, false]],
    'an abstract resource' => ['App\Http\Resources\BaseResource', [false, false, false]],
    'a collection of resources' => ['App\Http\Resources\PostCollection', [true, true, false]],
    'a JSON:API resource' => ['App\Http\Resources\AuthorResource', [true, false, true]],
    'a class that extends nothing' => ['App\Http\Resources\Summary', [false, false, false]],
    'a class the project does not declare' => ['App\Http\Resources\Missing', [false, false, false]],
]);

it('tells the resource a collection wraps its items in, as Laravel picks it', function (string $code, ?string $expected): void {
    $classes = appClasses([
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/Post.php' => 'class Post extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/TagResource.php' => 'class TagResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/Summary.php' => 'class Summary {}',
        'Http/Resources/BaseCollection.php' => "abstract class BaseCollection extends \\Illuminate\\Http\\Resources\\Json\\ResourceCollection\n{\n    public \$collects = TagResource::class;\n}",
        'Http/Resources/PostCollection.php' => $code,
    ]);

    expect(services()->classRoles()->collectedResource('App\Http\Resources\PostCollection', $classes))->toBe($expected);
})->with([
    'the class its attribute names' => ["#[\\Illuminate\\Http\\Resources\\Attributes\\Collects(TagResource::class)]\nclass PostCollection extends \\Illuminate\\Http\\Resources\\Json\\ResourceCollection\n{\n    public \$collects = PostResource::class;\n}", 'App\Http\Resources\TagResource'],
    'the class its property names' => ["class PostCollection extends \\Illuminate\\Http\\Resources\\Json\\ResourceCollection\n{\n    public \$collects = PostResource::class;\n}", 'App\Http\Resources\PostResource'],
    'the class the property of a parent names' => ['class PostCollection extends BaseCollection {}', 'App\Http\Resources\TagResource'],
    'the class named without Collection first' => ['class PostCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}', 'App\Http\Resources\Post'],
    'a property the source does not spell out' => ["class PostCollection extends \\Illuminate\\Http\\Resources\\Json\\ResourceCollection\n{\n    public \$collects = Resources::POST;\n}", null],
    'a class that is no resource' => ["class PostCollection extends \\Illuminate\\Http\\Resources\\Json\\ResourceCollection\n{\n    public \$collects = Summary::class;\n}", null],
    'a class that is no collection' => ["class PostCollection extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n    public \$collects = PostResource::class;\n}", null],
]);

it('names the resource a collection wraps its items in with Resource in place of Collection when no class has its name without it', function (): void {
    $classes = appClasses([
        'Http/Resources/TagResource.php' => 'class TagResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/TagCollection.php' => 'class TagCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
        'Http/Resources/Tags.php' => 'class Tags extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
    ]);

    expect(services()->classRoles()->collectedResource('App\Http\Resources\TagCollection', $classes))->toBe('App\Http\Resources\TagResource')
        ->and(services()->classRoles()->collectedResource('App\Http\Resources\Tags', $classes))->toBeNull();
});
