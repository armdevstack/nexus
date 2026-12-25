<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\EventListener;
use Nexus\Laravel\ModelEventClass;
use Nexus\Laravel\ModelEvents;
use Nexus\Laravel\ModelObserver;
use Nexus\Laravel\ProjectDispatch;
use Nexus\Laravel\ProjectEvents;
use Nexus\Php\BuildableClasses;
use Nexus\Php\CalledOn;
use Nexus\Php\ClassIndex;
use Nexus\Php\FrameworkRun;
use Nexus\Php\HandoverKind;

/**
 * @param array<string, list<string>> $bound each name => the classes the service container
 *                                           builds for it; any other name builds as itself
 *
 * @return BuildableClasses the classes the container builds, as the bindings say
 */
function builtAs(array $bound = []): BuildableClasses
{
    return new readonly class ($bound) implements BuildableClasses {
        /**
         * @param array<string, list<string>> $bound
         */
        public function __construct(private array $bound) {}

        /**
         * @return list<string> the classes bound to the type, or the type itself
         */
        #[Override]
        public function classesOf(string $type): array
        {
            return $this->bound[$type] ?? [$type];
        }
    };
}

/**
 * @param list<EventListener> $listeners
 *
 * @return list<string> each class and method Laravel runs for an object of the class handed
 *                      over as the kind says
 */
function runsFor(string $class, HandoverKind $kind, ClassIndex $classes, array $listeners = [], ?BuildableClasses $built = null): array
{
    return array_map(static fn(FrameworkRun $run): string => "{$run->class}::{$run->method}", projectDispatch(new ProjectEvents($listeners))->runFor($class, $kind, $classes, $built ?? builtAs()));
}

/**
 * @return list<string> each class and method Laravel runs as code calls the method on an
 *                      object of the class, or on the class itself for a static call, or the
 *                      method whose closures for an event it runs
 */
function runsWhenCalled(string $class, string $method, CalledOn $on, ClassIndex $classes, ProjectEvents $events): array
{
    return array_map(
        static fn(FrameworkRun $run): string => "{$run->class}::{$run->method}" . ($run->kept === null ? '' : " ({$run->kept} closures)"),
        projectDispatch($events)->onCalled($class, $method, $on, $classes, builtAs()),
    );
}

function projectDispatch(ProjectEvents $events): ProjectDispatch
{
    return new ProjectDispatch($events, services()->handlerMethods(), services()->classRoles(), services()->modelWrites(), services()->apiResources());
}

it('runs the listeners of an event as the dispatcher finds them, and nothing of the event itself', function (): void {
    $root = temporaryProject([
        'app/Events/BillingEvent.php' => classFile('App\Events', 'interface BillingEvent {}'),
        'app/Events/InvoicePaid.php' => classFile('App\Events', "class InvoicePaid implements BillingEvent\n{\n    public function handle() {}\n}"),
        'app/Listeners/SendReceipt.php' => classFile('App\Listeners', "class SendReceipt\n{\n    public function handle() {}\n}"),
        'app/Listeners/ArchiveInvoice.php' => classFile('App\Listeners', "class ArchiveInvoice\n{\n    public function __invoke() {}\n}"),
    ]);
    $listener = static fn(?string $event, ?string $class, ?string $method = null, bool $isClosure = false): EventListener => new EventListener($event, $class, $method, new SourceLocation('app/Providers/EventServiceProvider.php', 1), $isClosure);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $listeners = [
            $listener('App\Events\InvoicePaid', 'App\Listeners\SendReceipt'),
            $listener('App\Events\BillingEvent', 'App\Listeners\ArchiveInvoice', 'archive'),
            $listener('App\Events\*', 'App\Listeners\SendReceipt', 'handle'),
            $listener('App\Orders\*', 'App\Listeners\ShipOrder'),
            $listener('App\Events\InvoicePaid', 'App\Listeners\MissingListener'),
            $listener('App\Events\InvoicePaid', null, isClosure: true),
            $listener(null, 'App\Listeners\Unread'),
        ];

        expect(runsFor('App\Events\InvoicePaid', HandoverKind::Event, $classes, $listeners))->toBe([
            'App\Listeners\SendReceipt::handle',
            'App\Listeners\MissingListener::__invoke',
            'App\Listeners\ArchiveInvoice::__invoke',
        ]);
    } finally {
        removeDirectory($root);
    }
});

it('runs no listener of a job, a mail or a notification by its own name, which the dispatcher never hears', function (): void {
    $root = temporaryProject(['app/Jobs/SendInvoice.php' => classFile('App\Jobs', "class SendInvoice\n{\n    public function handle() {}\n}")]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $listeners = [new EventListener('App\*', 'App\Listeners\Audit', null, new SourceLocation('app/Providers/EventServiceProvider.php', 1))];

        expect(runsFor('App\Jobs\SendInvoice', HandoverKind::Job, $classes, $listeners))->toContain('App\Jobs\SendInvoice::handle')->not->toContain('App\Listeners\Audit::__invoke')
            ->and(runsFor('App\Mail\InvoiceMail', HandoverKind::Mail, $classes, $listeners))->not->toContain('App\Listeners\Audit::__invoke')
            ->and(runsFor('App\Notifications\InvoiceDue', HandoverKind::Notification, $classes, $listeners))->not->toContain('App\Listeners\Audit::__invoke')
            ->and(runsFor('App\Jobs\SendInvoice', HandoverKind::Event, $classes, $listeners))->toBe(['App\Listeners\Audit::__invoke']);
    } finally {
        removeDirectory($root);
    }
});

it('runs what Laravel runs on a JSON resource the code creates as it sends it, and on each item a collection wraps in its resource', function (): void {
    $classes = appClasses([
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/PostCollection.php' => 'class PostCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
        'Http/Resources/Summary.php' => 'class Summary {}',
    ]);
    $sent = ['toResponse', 'jsonSerialize', 'with', 'jsonOptions', 'withResponse'];
    $resolving = ['resolve', 'resolveResourceData', 'toAttributes', 'toArray'];
    $of = static fn(string $class, array $methods): array => array_map(static fn(string $method): string => "{$class}::{$method}", $methods);

    expect(runsFor('App\Http\Resources\PostResource', HandoverKind::Created, $classes))->toBe($of('App\Http\Resources\PostResource', [...$resolving, ...$sent]))
        ->and(runsFor('App\Http\Resources\PostCollection', HandoverKind::Created, $classes))->toBe([
            ...$of('App\Http\Resources\PostCollection', [...$resolving, ...$sent, 'paginationInformation']),
            ...$of('App\Http\Resources\PostResource', $resolving),
        ])
        ->and(runsFor('App\Http\Resources\PostResource', HandoverKind::Collected, $classes))->toBe($of('App\Http\Resources\PostResource', $resolving))
        ->and(runsFor('App\Http\Resources\Summary', HandoverKind::Created, $classes))->toBe([])
        ->and(runsFor('App\Http\Resources\Summary', HandoverKind::Collected, $classes))->toBe([]);
});

it('runs what Laravel runs on the JSON resource it turns a model, or a collection of models, into', function (): void {
    $classes = appClasses([
        'Models/Post.php' => 'class Post extends \Illuminate\Database\Eloquent\Model {}',
        'Models/Comment.php' => 'class Comment extends \Illuminate\Database\Eloquent\Model {}',
        'Models/Tag.php' => 'class Tag extends \Illuminate\Database\Eloquent\Model {}',
        'Http/Resources/PostResource.php' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/CommentResource.php' => 'class CommentResource extends \Illuminate\Http\Resources\Json\JsonResource {}',
        'Http/Resources/CommentCollection.php' => 'class CommentCollection extends \Illuminate\Http\Resources\Json\ResourceCollection {}',
    ]);
    $sent = ['toResponse', 'jsonSerialize', 'with', 'jsonOptions', 'withResponse'];
    $resolving = ['resolve', 'resolveResourceData', 'toAttributes', 'toArray'];
    $of = static fn(string $class, array $methods): array => array_map(static fn(string $method): string => "{$class}::{$method}", $methods);

    expect(runsFor('App\Models\Post', HandoverKind::ToResource, $classes))->toBe($of('App\Http\Resources\PostResource', [...$resolving, ...$sent]))
        ->and(runsFor('App\Models\Post', HandoverKind::ToResourceCollection, $classes))->toBe($of('App\Http\Resources\PostResource', $resolving))
        ->and(runsFor('App\Models\Comment', HandoverKind::ToResourceCollection, $classes))->toBe([
            ...$of('App\Http\Resources\CommentCollection', [...$resolving, ...$sent, 'paginationInformation']),
            ...$of('App\Http\Resources\CommentResource', $resolving),
        ])
        ->and(runsFor('App\Models\Tag', HandoverKind::ToResource, $classes))->toBe([])
        ->and(runsFor('App\Models\Tag', HandoverKind::ToResourceCollection, $classes))->toBe([]);
});

it('runs a class that dispatches itself as the Dispatchable trait it uses says: a job or an event', function (): void {
    $root = temporaryProject([
        'app/Jobs/SendInvoice.php' => classFile('App\Jobs', "class SendInvoice\n{\n    use \\Illuminate\\Foundation\\Bus\\Dispatchable;\n\n    public function handle() {}\n}"),
        'app/Events/InvoicePaid.php' => classFile('App\Events', "class InvoicePaid\n{\n    use \\Illuminate\\Foundation\\Events\\Dispatchable;\n\n    public function handle() {}\n}"),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $listeners = [
            new EventListener('App\Events\InvoicePaid', 'App\Listeners\SendReceipt', null, new SourceLocation('app/Providers/EventServiceProvider.php', 1)),
            new EventListener('Illuminate\Auth\Events\Registered', 'App\Listeners\CreateTeam', null, new SourceLocation('app/Providers/EventServiceProvider.php', 2)),
        ];

        expect(runsFor('App\Jobs\SendInvoice', HandoverKind::SelfDispatched, $classes, $listeners))->toBe(runsFor('App\Jobs\SendInvoice', HandoverKind::Job, $classes))->toContain('App\Jobs\SendInvoice::handle')
            ->and(runsFor('App\Events\InvoicePaid', HandoverKind::SelfDispatched, $classes, $listeners))->toBe(['App\Listeners\SendReceipt::__invoke'])
            ->and(runsFor('Illuminate\Auth\Events\Registered', HandoverKind::SelfDispatched, $classes, $listeners))->toBe(['App\Listeners\CreateTeam::__invoke']);
    } finally {
        removeDirectory($root);
    }
});

it('runs what broadcasts an event that should be broadcast, then its listeners', function (): void {
    $root = temporaryProject(['app/Events/InvoicePaid.php' => classFile('App\Events', "class InvoicePaid implements \\Illuminate\\Contracts\\Broadcasting\\ShouldBroadcastNow\n{\n    public function broadcastOn() {}\n}")]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $listeners = [new EventListener('App\Events\InvoicePaid', 'App\Listeners\SendReceipt', null, new SourceLocation('app/Providers/EventServiceProvider.php', 1))];
        $broadcast = ['broadcastWhen', 'broadcastOn', 'broadcastWith', 'broadcastAs', 'broadcastConnections', 'broadcastQueue', 'broadcastVia', 'shouldBroadcastNow', 'uniqueId', 'uniqueFor', 'uniqueVia', 'middleware', 'failed'];

        expect(runsFor('App\Events\InvoicePaid', HandoverKind::Event, $classes, $listeners))
            ->toBe([...array_map(static fn(string $method): string => "App\\Events\\InvoicePaid::{$method}", $broadcast), 'App\Listeners\SendReceipt::__invoke']);
    } finally {
        removeDirectory($root);
    }
});

it('runs the listeners of the events Laravel fires as it sends a mail or a notification, and those of a mail for a notification sent as one', function (): void {
    $root = temporaryProject([
        'app/Notifications/InvoiceDue.php' => classFile('App\Notifications', "class InvoiceDue extends \\Illuminate\\Notifications\\Notification\n{\n    public function toMail(\$notifiable) {}\n}"),
        'app/Notifications/InvoicePaid.php' => classFile('App\Notifications', "class InvoicePaid extends \\Illuminate\\Notifications\\Notification\n{\n    public function toArray(\$notifiable) {}\n}"),
    ]);
    $listener = static fn(string $event, string $class): EventListener => new EventListener($event, $class, null, new SourceLocation('app/Providers/EventServiceProvider.php', 1));

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $listeners = [
            $listener('Illuminate\Mail\Events\MessageSending', 'App\Listeners\AddMailHeaders'),
            $listener('Illuminate\Mail\Events\MessageSent', 'App\Listeners\LogSentMail'),
            $listener('Illuminate\Notifications\Events\NotificationSent', 'App\Listeners\LogNotification'),
            $listener('Illuminate\Notifications\Events\*', 'App\Listeners\CountNotifications'),
        ];
        $only = static fn(array $runs): array => array_values(array_filter($runs, static fn(string $run): bool => str_starts_with($run, 'App\\Listeners\\')));

        expect($only(runsFor('App\Mail\InvoiceMail', HandoverKind::Mail, $classes, $listeners)))->toBe(['App\Listeners\AddMailHeaders::__invoke', 'App\Listeners\LogSentMail::__invoke'])
            ->and($only(runsFor('App\Notifications\InvoicePaid', HandoverKind::Notification, $classes, $listeners)))->toBe(['App\Listeners\CountNotifications::__invoke', 'App\Listeners\LogNotification::__invoke'])
            ->and($only(runsFor('App\Notifications\InvoiceDue', HandoverKind::Notification, $classes, $listeners)))->toBe(['App\Listeners\CountNotifications::__invoke', 'App\Listeners\LogNotification::__invoke', 'App\Listeners\AddMailHeaders::__invoke', 'App\Listeners\LogSentMail::__invoke']);
    } finally {
        removeDirectory($root);
    }
});

it('matches an event against the names listeners are registered for as the dispatcher does: by case, a leading backslash never matching', function (): void {
    $root = temporaryProject(['app/Events/InvoicePaid.php' => classFile('App\Events', 'class InvoicePaid {}')]);
    $listener = static fn(string $event, string $class): EventListener => new EventListener($event, $class, null, new SourceLocation('app/Providers/EventServiceProvider.php', 1));

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $listeners = [
            $listener('App\Events\InvoicePaid', 'App\Listeners\SendReceipt'),
            $listener('app\events\invoicepaid', 'App\Listeners\LowercaseName'),
            $listener('\App\Events\InvoicePaid', 'App\Listeners\LeadingBackslash'),
            $listener('app\Events\*', 'App\Listeners\LowercasePattern'),
        ];

        expect(runsFor('App\Events\InvoicePaid', HandoverKind::Event, $classes, $listeners))->toBe(['App\Listeners\SendReceipt::__invoke']);
    } finally {
        removeDirectory($root);
    }
});

it('runs a listener named by an interface as each class the service container may build for it, with the methods each has', function (): void {
    $root = temporaryProject([
        'app/Events/InvoicePaid.php' => classFile('App\Events', 'class InvoicePaid {}'),
        'app/Listeners/InvoiceRecorder.php' => classFile('App\Listeners', "class InvoiceRecorder\n{\n    public function handle() {}\n}"),
        'app/Listeners/AuditRecorder.php' => classFile('App\Listeners', "class AuditRecorder\n{\n    public function __invoke() {}\n}"),
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $listeners = [new EventListener('App\Events\InvoicePaid', 'App\Contracts\RecordsInvoices', null, new SourceLocation('app/Providers/EventServiceProvider.php', 1))];
        $built = builtAs(['App\Contracts\RecordsInvoices' => ['App\Listeners\InvoiceRecorder', 'App\Listeners\AuditRecorder']]);

        expect(runsFor('App\Events\InvoicePaid', HandoverKind::Event, $classes, $listeners, $built))->toBe(['App\Listeners\InvoiceRecorder::handle', 'App\Listeners\AuditRecorder::__invoke'])
            ->and(runsFor('App\Events\InvoicePaid', HandoverKind::Event, $classes, $listeners, builtAs(['App\Contracts\RecordsInvoices' => []])))->toBe([]);
    } finally {
        removeDirectory($root);
    }
});

it('runs, for a write of a model, what the event class of each event it fires runs, then the listeners of the event, its observers among them', function (): void {
    $classes = appClasses([
        'Events/PostCreated.php' => 'class PostCreated {}',
        'Listeners/Notify.php' => "class Notify\n{\n    public function handle() {}\n}",
        'Listeners/Audit.php' => "class Audit\n{\n    public function handle() {}\n}",
        'Observers/PostObserver.php' => "class PostObserver\n{\n    public function creating() {}\n\n    public function created() {}\n\n    public function saving() {}\n\n    public function saved() {}\n}",
        'Observers/RoleObserver.php' => "class RoleObserver\n{\n    public function trashed() {}\n\n    public function deleting() {}\n\n    public function deleted() {}\n}",
    ]);
    $at = new SourceLocation('app/Providers/EventServiceProvider.php', 1);
    $events = new ProjectEvents(
        [new EventListener('App\Events\PostCreated', 'App\Listeners\Notify', null, $at), new EventListener('eloquent.*', 'App\Listeners\Audit', null, $at)],
        new ModelEvents(
            [
                new ModelObserver('App\Models\Post', 'App\Observers\PostObserver', $at, ['creating', 'created', 'saving', 'saved']),
                new ModelObserver('Spatie\Permission\Models\Role', 'App\Observers\RoleObserver', $at, ['trashed', 'deleting', 'deleted']),
            ],
            [new ModelEventClass('App\Models\Post', 'created', 'App\Events\PostCreated', $at)],
            ['App\Models\Post', 'App\Models\Tag'],
        ),
    );

    expect(runsWhenCalled('App\Models\Post', 'create', CalledOn::ClassName, $classes, $events))->toBe([
        'App\Observers\PostObserver::saving',
        'App\Listeners\Audit::handle',
        'App\Observers\PostObserver::creating',
        'App\Listeners\Notify::handle',
        'App\Observers\PostObserver::created',
        'App\Observers\PostObserver::saved',
    ])->and(runsWhenCalled('App\Models\Tag', 'increment', CalledOn::Instance, $classes, $events))->toBe(['App\Listeners\Audit::handle'])
        ->and(runsWhenCalled('Spatie\Permission\Models\Role', 'delete', CalledOn::Instance, $classes, $events))->toBe([
            'App\Observers\RoleObserver::deleting',
            'App\Listeners\Audit::handle',
            'App\Observers\RoleObserver::trashed',
            'App\Observers\RoleObserver::deleted',
        ])
        ->and(runsWhenCalled('App\Models\Post', 'update', CalledOn::ClassName, $classes, $events))->toBe([])
        ->and(runsWhenCalled('App\Models\Post', 'saveQuietly', CalledOn::Instance, $classes, $events))->toBe([])
        ->and(runsWhenCalled('App\Services\Draft', 'save', CalledOn::Instance, $classes, $events))->toBe([]);
});

it('runs, for a write of a model, the closures each boot method of the model registers for each event it fires, before the other listeners', function (): void {
    $classes = appClasses([
        'Models/Post.php' => "class Post extends \\Illuminate\\Database\\Eloquent\\Model\n{\n    use Concerns\\HasSlug;\n\n    protected static function booted() {}\n}",
        'Models/Concerns/HasSlug.php' => "trait HasSlug\n{\n    public static function bootHasSlug() {}\n}",
        'Observers/PostObserver.php' => "class PostObserver\n{\n    public function created() {}\n}",
    ]);
    $at = new SourceLocation('app/Models/Post.php', 1);
    $events = new ProjectEvents([], new ModelEvents([new ModelObserver('App\Models\Post', 'App\Observers\PostObserver', $at, ['created'])], [], ['App\Models\Post']));

    expect(runsWhenCalled('App\Models\Post', 'delete', CalledOn::Instance, $classes, $events))->toBe([
        'App\Models\Post::bootHasSlug (deleting closures)',
        'App\Models\Post::booted (deleting closures)',
        'App\Models\Post::bootHasSlug (trashed closures)',
        'App\Models\Post::booted (trashed closures)',
        'App\Models\Post::bootHasSlug (deleted closures)',
        'App\Models\Post::booted (deleted closures)',
    ])->and(runsWhenCalled('App\Models\Post', 'replicate', CalledOn::Instance, $classes, $events))->toBe([
        'App\Models\Post::bootHasSlug (replicating closures)',
        'App\Models\Post::booted (replicating closures)',
    ])->and(array_slice(runsWhenCalled('App\Models\Post', 'create', CalledOn::ClassName, $classes, $events), 4, 3))->toBe([
        'App\Models\Post::bootHasSlug (created closures)',
        'App\Models\Post::booted (created closures)',
        'App\Observers\PostObserver::created',
    ]);
});
