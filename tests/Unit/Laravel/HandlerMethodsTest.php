<?php

declare(strict_types=1);

use Nexus\Php\HandoverKind;

it('tells the methods the bus and the queue run for a job', function (): void {
    $classes = appClasses([
        'Jobs/SendInvoice.php' => "class SendInvoice\n{\n    public function handle() {}\n}",
        'Jobs/ArchiveInvoice.php' => "class ArchiveInvoice\n{\n    public function __invoke() {}\n}",
    ]);
    $hooks = ['middleware', 'failed', 'displayName', 'tries', 'backoff', 'retryUntil', 'uniqueId', 'uniqueFor', 'uniqueVia', 'debounceId', 'debounceVia', 'shouldFailOnTimeout', 'messageGroup', 'deduplicationId', 'queue'];

    expect(services()->handlerMethods()->forJob('App\Jobs\SendInvoice', $classes))->toBe(['handle', ...$hooks])
        ->and(services()->handlerMethods()->forJob('App\Jobs\ArchiveInvoice', $classes))->toBe(['__invoke', ...$hooks]);
});

it('tells the methods the dispatcher and the queue run for a listener, those of the queue only when it is queued', function (): void {
    $classes = appClasses([
        'Listeners/SendReceipt.php' => "class SendReceipt\n{\n    public function handle(\$event) {}\n}",
        'Listeners/ArchiveInvoice.php' => "class ArchiveInvoice implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function __invoke(\$event) {}\n}",
    ]);

    expect(services()->handlerMethods()->forListener('App\Listeners\SendReceipt', 'handle', $classes))->toBe(['handle'])
        ->and(services()->handlerMethods()->forListener('App\Listeners\ArchiveInvoice', 'archive', $classes))->toBe([
            '__invoke', 'shouldQueue', 'viaConnection', 'viaQueue', 'withDelay', 'backoff', 'retryUntil', 'tries', 'messageGroup', 'deduplicator', 'deduplicationId', 'middleware', 'uniqueId', 'uniqueFor', 'uniqueVia', 'debounceId', 'debounceVia', 'failed',
        ]);
});

it('tells the methods Laravel runs for a notification, those of the queue only when it is queued', function (): void {
    $classes = appClasses([
        'Notifications/BaseNotification.php' => "class BaseNotification extends \\Illuminate\\Notifications\\Notification\n{\n    public function toArray(\$notifiable) {}\n}",
        'Notifications/InvoiceDue.php' => "class InvoiceDue extends BaseNotification\n{\n    public function toMail(\$notifiable) {}\n\n    public function total() {}\n}",
        'Notifications/InvoicePaid.php' => "class InvoicePaid extends BaseNotification implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n}",
    ]);
    $sent = ['via', 'shouldSend', 'afterSending', 'databaseType', 'initialDatabaseReadAtValue'];

    expect(services()->handlerMethods()->forNotification('App\Notifications\InvoiceDue', $classes))->toBe([...$sent, 'toMail', 'toArray'])
        ->and(services()->handlerMethods()->forNotification('App\Notifications\InvoicePaid', $classes))->toBe([
            ...$sent, 'viaConnections', 'viaQueues', 'withDelay', 'messageGroup', 'withMessageGroups', 'deduplicationId', 'withDeduplicators', 'middleware', 'failed', 'backoff', 'retryUntil', 'toArray',
        ]);
});

it('tells the methods Laravel runs to build a mail and to queue it', function (): void {
    expect(services()->handlerMethods()->forMail())->toBe(['build', 'envelope', 'content', 'attachments', 'headers', 'middleware', 'messageGroup', 'deduplicationId', 'failed', 'backoff', 'retryUntil']);
});

it('tells the methods Laravel runs for an event it broadcasts, and none for another event', function (): void {
    $classes = appClasses([
        'Events/InvoicePaid.php' => "class InvoicePaid implements \\Illuminate\\Contracts\\Broadcasting\\ShouldBroadcast\n{\n}",
        'Events/InvoiceDue.php' => "class InvoiceDue\n{\n    public function handle() {}\n}",
    ]);

    expect(services()->handlerMethods()->forEvent('App\Events\InvoicePaid', $classes))->toBe([
        'broadcastWhen', 'broadcastOn', 'broadcastWith', 'broadcastAs', 'broadcastConnections', 'broadcastQueue', 'broadcastVia', 'shouldBroadcastNow', 'uniqueId', 'uniqueFor', 'uniqueVia', 'middleware', 'failed',
    ])->and(services()->handlerMethods()->forEvent('App\Events\InvoiceDue', $classes))->toBe([]);
});

it('tells the methods Laravel runs on what a method it runs returns', function (string $class, string $method, array $expected): void {
    $classes = appClasses([
        'Jobs/SendInvoice.php' => "class SendInvoice implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    public function handle() {}\n}",
        'Notifications/InvoiceDue.php' => "class InvoiceDue extends \\Illuminate\\Notifications\\Notification\n{\n}",
        'Http/Controllers/InvoiceController.php' => "class InvoiceController\n{\n    public static function middleware() {}\n}",
    ]);

    expect(services()->handlerMethods()->onReturned($class, $method, $classes))->toBe($expected);
})->with([
    'the middleware of a job' => ['App\Jobs\SendInvoice', 'middleware', ['handle']],
    'the channels of a notification' => ['App\Notifications\InvoiceDue', 'via', ['send']],
    'the mail of a notification' => ['App\Notifications\InvoiceDue', 'toMail', ['build', 'envelope', 'content', 'attachments', 'headers']],
    'the message of another channel' => ['App\Notifications\InvoiceDue', 'toArray', []],
    'the middleware of a controller, which is not queued' => ['App\Http\Controllers\InvoiceController', 'middleware', []],
    'another method of a job' => ['App\Jobs\SendInvoice', 'handle', []],
]);

it('tells the events Laravel fires as it sends a mail or a notification, and none as it runs a job', function (): void {
    $classes = appClasses([
        'Notifications/InvoiceDue.php' => "class InvoiceDue extends \\Illuminate\\Notifications\\Notification\n{\n    public function toMail(\$notifiable) {}\n}",
        'Notifications/InvoicePaid.php' => "class InvoicePaid extends \\Illuminate\\Notifications\\Notification\n{\n    public function toArray(\$notifiable) {}\n}",
    ]);
    $mail = ['Illuminate\Mail\Events\MessageSending', 'Illuminate\Mail\Events\MessageSent'];
    $notification = ['Illuminate\Notifications\Events\NotificationSending', 'Illuminate\Notifications\Events\NotificationSent', 'Illuminate\Notifications\Events\NotificationFailed', 'Illuminate\Notifications\Events\NotificationSkipped'];

    expect(services()->handlerMethods()->firedEvents('App\Mail\InvoiceMail', HandoverKind::Mail, $classes))->toBe($mail)
        ->and(services()->handlerMethods()->firedEvents('App\Notifications\InvoicePaid', HandoverKind::Notification, $classes))->toBe($notification)
        ->and(services()->handlerMethods()->firedEvents('App\Notifications\InvoiceDue', HandoverKind::Notification, $classes))->toBe([...$notification, ...$mail])
        ->and(services()->handlerMethods()->firedEvents('App\Jobs\SendInvoice', HandoverKind::Job, $classes))->toBe([]);
});

it('takes a class that extends a notification of the framework as a notification the mail channel sends, with the methods its toMail() calls', function (): void {
    $classes = appClasses([
        'Notifications/ResetPasswordNotification.php' => "class ResetPasswordNotification extends \\Illuminate\\Auth\\Notifications\\ResetPassword implements \\Illuminate\\Contracts\\Queue\\ShouldQueue\n{\n    use \\Illuminate\\Bus\\Queueable;\n\n    public function handle() {}\n\n    protected function resetUrl(\$notifiable) {}\n}",
        'Notifications/VerifyEmailNotification.php' => "class VerifyEmailNotification extends \\Illuminate\\Auth\\Notifications\\VerifyEmail\n{\n    public function via(\$notifiable) {}\n}",
    ]);
    $handlers = services()->handlerMethods();
    $sent = ['via', 'shouldSend', 'afterSending', 'databaseType', 'initialDatabaseReadAtValue'];
    $queued = ['viaConnections', 'viaQueues', 'withDelay', 'messageGroup', 'withMessageGroups', 'deduplicationId', 'withDeduplicators', 'middleware', 'failed', 'backoff', 'retryUntil'];

    expect($handlers->forNotification('App\Notifications\ResetPasswordNotification', $classes))->toBe([...$sent, ...$queued, 'resetUrl', 'buildMailMessage'])
        ->and($handlers->forNotification('App\Notifications\VerifyEmailNotification', $classes))->toBe([...$sent, 'verificationUrl', 'buildMailMessage'])
        ->and($handlers->firedEvents('App\Notifications\VerifyEmailNotification', HandoverKind::Notification, $classes))->toContain('Illuminate\Mail\Events\MessageSent')
        ->and($handlers->onReturned('App\Notifications\VerifyEmailNotification', 'via', $classes))->toBe(['send'])
        ->and($handlers->onReturned('App\Notifications\ResetPasswordNotification', 'middleware', $classes))->toBe(['handle']);
});

it('tells the methods Blade runs of a component as a view renders it: every public method, and none of another class', function (): void {
    $classes = appClasses([
        'View/Components/Alert.php' => "class Alert extends \\Illuminate\\View\\Component\n{\n    public function __construct(public string \$type) {}\n\n    public function render() {}\n\n    public function isError() {}\n\n    protected function icon() {}\n}",
        'View/Badge.php' => "class Badge\n{\n    public function render() {}\n}",
    ]);

    expect(services()->handlerMethods()->forComponent('App\View\Components\Alert', $classes))->toBe(['__construct', 'render', 'isError'])
        ->and(services()->handlerMethods()->forComponent('App\View\Badge', $classes))->toBe([]);
});

it('tells the methods Livewire runs of a component as a view renders it: every method, as its view runs in the scope of the component', function (): void {
    $classes = appClasses([
        'Livewire/Counter.php' => "class Counter extends \\Livewire\\Component\n{\n    public function mount() {}\n\n    public function increment() {}\n\n    protected function step() {}\n\n    private function total() {}\n}",
    ]);

    expect(services()->handlerMethods()->forComponent('App\Livewire\Counter', $classes))->toBe(['mount', 'increment', 'step', 'total']);
});

it('tells the methods Livewire runs of a component a route shows as a page: all of them, render() and mount() first', function (string $class, string $method, array $expected): void {
    $classes = appClasses([
        'Livewire/Dashboard.php' => "class Dashboard extends \\Livewire\\Component\n{\n    public function save() {}\n\n    public function render() {}\n\n    public function mount() {}\n\n    private function totals() {}\n}",
        'Livewire/Export.php' => "class Export extends \\Livewire\\Component\n{\n    public function __invoke() {}\n}",
        'Http/PostController.php' => "class PostController\n{\n    public function __invoke() {}\n}",
    ]);

    expect(services()->handlerMethods()->forLivewirePage($class, $method, $classes))->toBe($expected);
})->with([
    'a component the route gives alone' => ['App\Livewire\Dashboard', '__invoke', ['render', 'mount', 'save', 'totals']],
    'a route that names another method of it' => ['App\Livewire\Dashboard', 'save', []],
    'a component that declares __invoke() itself' => ['App\Livewire\Export', '__invoke', []],
    'a controller' => ['App\Http\PostController', '__invoke', []],
]);

it('tells the methods Laravel runs on a JSON resource it sends, and on each item a collection wraps in one', function (): void {
    $classes = appClasses([
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/PostCollection.php' => 'class PostCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
        'Http/Resources/AuthorResource.php' => 'class AuthorResource extends \Illuminate\Http\Resources\JsonApi\JsonApiResource {}',
        'Http/Resources/Summary.php' => 'class Summary {}',
    ]);
    $handlers = services()->handlerMethods();
    $sent = ['toResponse', 'jsonSerialize', 'with', 'jsonOptions', 'withResponse'];
    $resolving = ['resolve', 'resolveResourceData', 'toAttributes', 'toArray'];
    $jsonApi = ['toId', 'toType', 'toRelationships', 'toLinks', 'toMeta'];

    expect($handlers->forResource('App\Http\Resources\PostResource', $classes))->toBe([...$resolving, ...$sent])
        ->and($handlers->forResource('App\Http\Resources\PostCollection', $classes))->toBe([...$resolving, ...$sent, 'paginationInformation'])
        ->and($handlers->forResource('App\Http\Resources\AuthorResource', $classes))->toBe([...$resolving, ...$jsonApi, ...$sent])
        ->and($handlers->forResource('App\Http\Resources\Summary', $classes))->toBe([])
        ->and($handlers->forCollectedResource('App\Http\Resources\PostResource', $classes))->toBe($resolving)
        ->and($handlers->forCollectedResource('App\Http\Resources\AuthorResource', $classes))->toBe([...$resolving, ...$jsonApi])
        ->and($handlers->forCollectedResource('App\Http\Resources\Summary', $classes))->toBe([]);
});
