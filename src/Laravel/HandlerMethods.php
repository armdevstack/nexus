<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\HandoverKind;

/**
 * Tells the methods Laravel runs for a job, an event, a mail or a notification handed to it,
 * for a listener of an event, of a component a view renders, of a Livewire component a route
 * shows as a page, and of a JSON resource it sends.
 */
final readonly class HandlerMethods
{
    /**
     * The notifications of the framework a class of the project may extend, each with the
     * methods its `toMail()` calls, which the class may declare in its place: the mail channel
     * sends them, as their `via()` says.
     */
    private const array FRAMEWORK_MAIL_METHODS = [
        ClassRoles::RESET_PASSWORD => ['resetUrl', 'buildMailMessage'],
        ClassRoles::VERIFY_EMAIL => ['verificationUrl', 'buildMailMessage'],
    ];

    /**
     * The methods `Mailable::send()` runs to build the mail.
     */
    private const array MAIL_METHODS = ['build', 'envelope', 'content', 'attachments', 'headers'];

    /**
     * The methods `Mailable::queue()` and `SendQueuedMailable` run for a mail that is queued.
     */
    private const array QUEUED_MAIL_METHODS = ['middleware', 'messageGroup', 'deduplicationId', 'failed', 'backoff', 'retryUntil'];

    /**
     * The method of queued work that names the middleware the queue sends it through.
     */
    private const string MIDDLEWARE = 'middleware';

    /**
     * The method of a notification that names its channels, and the method the channel
     * manager runs on a channel of a class the notification names.
     */
    private const array CHANNELS = ['via', 'send'];

    /**
     * The method of a notification that the mail channel sends it through, also as a
     * `Mailable` it returns.
     */
    private const string TO_MAIL = 'tomail';

    /**
     * The events the mailer fires as it sends a mail.
     */
    private const array MAIL_EVENTS = ['Illuminate\Mail\Events\MessageSending', 'Illuminate\Mail\Events\MessageSent'];

    /**
     * The events `NotificationSender` fires as it sends a notification through a channel, or
     * skips it, or the channel fails.
     */
    private const array NOTIFICATION_EVENTS = ['Illuminate\Notifications\Events\NotificationSending', 'Illuminate\Notifications\Events\NotificationSent', 'Illuminate\Notifications\Events\NotificationFailed', 'Illuminate\Notifications\Events\NotificationSkipped'];

    /**
     * The methods `NotificationSender` and the database channel ask a notification, besides
     * the one of each channel.
     */
    private const array NOTIFICATION_METHODS = ['via', 'shouldSend', 'afterSending', 'databaseType', 'initialDatabaseReadAtValue'];

    /**
     * The methods `NotificationSender` and `SendQueuedNotifications` run for a notification
     * that is queued.
     */
    private const array QUEUED_NOTIFICATION_METHODS = ['viaConnections', 'viaQueues', 'withDelay', 'messageGroup', 'withMessageGroups', 'deduplicationId', 'withDeduplicators', 'middleware', 'failed', 'backoff', 'retryUntil'];

    /**
     * A method a channel asks a notification for its message, such as `toMail()`.
     */
    private const string CHANNEL_METHOD = '/^to[A-Z]/';

    /**
     * The methods Livewire surely runs of a page for the request that shows it, when it has
     * them, lowercase, the one that renders it first.
     */
    private const array PAGE_METHODS = ['render', 'mount'];

    private const string HANDLE = 'handle';

    private const string INVOKE = '__invoke';

    /**
     * The methods of a job the bus, the queue and its worker run besides the one that handles
     * it: `CallQueuedHandler`, `Queue::createObjectPayload()`, `UniqueLock`, `DebounceLock`,
     * the worker's timeout, the SQS queue and `Bus\Dispatcher::pushCommandToQueue()`.
     */
    private const array JOB_METHODS = ['middleware', 'failed', 'displayName', 'tries', 'backoff', 'retryUntil', 'uniqueId', 'uniqueFor', 'uniqueVia', 'debounceId', 'debounceVia', 'shouldFailOnTimeout', 'messageGroup', 'deduplicationId', 'queue'];

    /**
     * The methods Laravel asks an event it broadcasts: the event dispatcher, the broadcast
     * manager and `PendingBroadcast` before it is queued, `UniqueLock` for one that should be
     * unique, and `BroadcastEvent` as it runs.
     */
    private const array BROADCAST_METHODS = ['broadcastWhen', 'broadcastOn', 'broadcastWith', 'broadcastAs', 'broadcastConnections', 'broadcastQueue', 'broadcastVia', 'shouldBroadcastNow', 'uniqueId', 'uniqueFor', 'uniqueVia', 'middleware', 'failed'];

    /**
     * The methods of a queued listener the dispatcher and `CallQueuedListener` run besides the
     * one that handles the event.
     */
    private const array QUEUED_LISTENER_METHODS = ['shouldQueue', 'viaConnection', 'viaQueue', 'withDelay', 'backoff', 'retryUntil', 'tries', 'messageGroup', 'deduplicator', 'deduplicationId', 'middleware', 'uniqueId', 'uniqueFor', 'uniqueVia', 'debounceId', 'debounceVia', 'failed'];

    /**
     * The methods Laravel runs on a JSON resource it sends: those `ResourceResponse` runs as
     * the resource makes its response, and `jsonSerialize()`, which `json_encode()` runs on a
     * resource inside other JSON, such as a prop of an Inertia page.
     */
    private const array SENT_RESOURCE_METHODS = ['toResponse', 'jsonSerialize', 'with', 'jsonOptions', 'withResponse'];

    /**
     * The method `PaginatedResourceResponse` asks a collection of resources it sends a
     * paginator in, for the links and the meta of the pages.
     */
    private const string PAGINATION_INFORMATION = 'paginationInformation';

    /**
     * The methods `JsonResource::resolve()` runs to turn a resource into an array, also for
     * each item a collection of resources wraps in one: `toAttributes()` gives `toArray()`
     * unless a resource declares its own.
     */
    private const array RESOLVING_METHODS = ['resolve', 'resolveResourceData', 'toAttributes', 'toArray'];

    /**
     * The methods `JsonApiResource` runs besides, for the document of a JSON:API resource.
     */
    private const array JSON_API_METHODS = ['toId', 'toType', 'toRelationships', 'toLinks', 'toMeta'];

    /**
     * @param ClassRoles $roles tells what Laravel takes a class for
     */
    public function __construct(
        private ClassRoles $roles,
    ) {}

    /**
     * @return list<string> the methods the bus runs for a job: `handle()`, or `__invoke()`
     *                      without one, as `Bus\Dispatcher` calls them, then those the bus, the
     *                      queue and its worker ask it, such as `middleware()`, `failed()` and
     *                      `uniqueId()`, whether or not the class has them
     */
    public function forJob(string $class, ClassIndex $classes): array
    {
        return [$this->handler($class, self::HANDLE, $classes), ...self::JOB_METHODS];
    }

    /**
     * @return list<string> the methods Laravel asks an event it broadcasts, for one that should
     *                      be broadcast; none for another event, whose listeners run instead
     */
    public function forEvent(string $class, ClassIndex $classes): array
    {
        return $this->roles->isBroadcast($class, $classes) ? self::BROADCAST_METHODS : [];
    }

    /**
     * @return list<string> the methods Laravel runs to build a mail, and to queue it
     */
    public function forMail(): array
    {
        return [...self::MAIL_METHODS, ...self::QUEUED_MAIL_METHODS];
    }

    /**
     * @return list<string> the events Laravel fires as it sends a mail, and as it sends a
     *                      notification, with those of a mail for one the mail channel sends;
     *                      none for an object handed over otherwise, whose run fires none
     */
    public function firedEvents(string $class, HandoverKind $kind, ClassIndex $classes): array
    {
        return match ($kind) {
            HandoverKind::Mail => self::MAIL_EVENTS,
            HandoverKind::Notification => [...self::NOTIFICATION_EVENTS, ...($this->sendsMail($class, $classes) ? self::MAIL_EVENTS : [])],
            default => [],
        };
    }

    /**
     * The methods Laravel runs on each object a method returns when Laravel runs the method
     * itself: `handle()` of each middleware the `middleware()` of a job, a queued listener, a
     * mail, a notification or a broadcast event returns, as the queue sends the work through
     * them; `send()` of each channel class a notification's `via()` names, which the channel
     * manager builds; and the methods that build a `Mailable` a notification's `toMail()`
     * returns, which the mail channel sends.
     *
     * @return list<string> none for any other method
     */
    public function onReturned(string $class, string $method, ClassIndex $classes): array
    {
        $method = strtolower($method);
        $notification = $this->roles->isNotification($class, $classes);

        return match (true) {
            $method === self::MIDDLEWARE && $this->roles->isQueuedWork($class, $classes) => [self::HANDLE],
            $notification && $method === self::CHANNELS[0] => [self::CHANNELS[1]],
            $notification && $method === self::TO_MAIL => self::MAIL_METHODS,
            default => [],
        };
    }

    /**
     * @return list<string> the methods Laravel asks a notification, such as `via()` and
     *                      `shouldSend()`, those of the queue for one that is queued, the
     *                      `to...()` method of each channel it is sent through, and for one
     *                      that extends a notification of the framework, those its `toMail()`
     *                      calls, such as `resetUrl()` of `ResetPassword`
     */
    public function forNotification(string $class, ClassIndex $classes): array
    {
        $queued = $this->roles->isQueued($class, $classes) ? self::QUEUED_NOTIFICATION_METHODS : [];
        $framework = $this->roles->frameworkNotification($class, $classes);
        $mailed = $framework === null ? [] : self::FRAMEWORK_MAIL_METHODS[$framework];

        return array_values(array_unique([...self::NOTIFICATION_METHODS, ...$queued, ...$this->channelMethods($class, $classes), ...$mailed]));
    }

    /**
     * @param string $method the method the listener is registered with
     *
     * @return list<string> the method that handles the event, `__invoke()` when the listener
     *                      has not the one named, as the dispatcher falls back on it, and for a
     *                      queued listener those the dispatcher and the queue ask it, such as
     *                      `shouldQueue()`, `viaQueue()` and `failed()`, whether or not it has
     *                      them
     */
    public function forListener(string $listener, string $method, ClassIndex $classes): array
    {
        $queued = $this->roles->isQueued($listener, $classes);

        return [$this->handler($listener, $method, $classes), ...$queued ? self::QUEUED_LISTENER_METHODS : []];
    }

    /**
     * @return list<string> the methods Laravel runs of a component as a view renders it: for a
     *                      Blade component, its constructor, as the container builds it, then
     *                      `withName()`, `shouldRender()`, `render()` and `data()`, which hands
     *                      the template each public method to call, so every public method
     *                      counts; for a Livewire component, every method a call on `$this` in
     *                      it may run, as Livewire runs its lifecycle hooks, such as `mount()` and
     *                      `render()`, renders its view in the scope of the component, where the
     *                      template may call any of them, and runs its actions for the page that
     *                      shows it; none for a class that is no component
     */
    public function forComponent(string $class, ClassIndex $classes): array
    {
        return match (true) {
            $this->roles->isBladeComponent($class, $classes) => $classes->publicMethods($class),
            $this->roles->isLivewireComponent($class, $classes) => $classes->methodsOf($class),
            default => [],
        };
    }

    /**
     * @param string $method the method the route names, `__invoke` for a route given the class
     *                       alone
     *
     * @return list<string> the methods Livewire runs of a component a route shows as a whole
     *                      page, through the `__invoke()` Livewire's `Component` gives: those
     *                      {@see forComponent()} tells, `render()` and `mount()` first, as
     *                      Livewire runs its lifecycle hooks for the request, asks it for what
     *                      it needs, such as `rules()`, renders its view in its scope and runs
     *                      its actions for the page; none when the route names another method,
     *                      the class is no Livewire component, or the project declares its
     *                      `__invoke()`
     */
    public function forLivewirePage(string $class, string $method, ClassIndex $classes): array
    {
        if (strcasecmp($method, self::INVOKE) !== 0 || $classes->composedMethod($class, $method) !== null || ! $this->roles->isLivewireComponent($class, $classes)) {
            return [];
        }

        $methods = $this->forComponent($class, $classes);
        $rank = array_flip(self::PAGE_METHODS);
        usort($methods, static fn(string $a, string $b): int => ($rank[strtolower($a)] ?? count($rank)) <=> ($rank[strtolower($b)] ?? count($rank)));

        return $methods;
    }

    /**
     * @return list<string> the methods Laravel runs on a JSON resource it sends, as a
     *                      response or inside other JSON, whether or not the class has them:
     *                      those that resolve it first, `toArray()` among them, then those of
     *                      its response, with `paginationInformation()` for a collection of
     *                      resources; none for an object of another class
     */
    public function forResource(string $class, ClassIndex $classes): array
    {
        if (! $this->roles->isJsonResource($class, $classes)) {
            return [];
        }

        $paginated = $this->roles->isResourceCollection($class, $classes) ? [self::PAGINATION_INFORMATION] : [];

        return [...$this->resolvingMethods($class, $classes), ...self::SENT_RESOURCE_METHODS, ...$paginated];
    }

    /**
     * @return list<string> the methods that resolve a JSON resource a collection wraps an item
     *                      in, as the collection resolves; none for an object of another class
     */
    public function forCollectedResource(string $class, ClassIndex $classes): array
    {
        return $this->roles->isJsonResource($class, $classes) ? $this->resolvingMethods($class, $classes) : [];
    }

    /**
     * Whether the notification has a `toMail()`, through which the mail channel sends it, its
     * own or that of a notification of the framework it extends.
     */
    private function sendsMail(string $class, ClassIndex $classes): bool
    {
        return in_array(self::TO_MAIL, array_map(strtolower(...), $this->channelMethods($class, $classes)), true)
            || $this->roles->frameworkNotification($class, $classes) !== null;
    }

    /**
     * @return string the method, or `__invoke()` when the class has not the one named
     */
    private function handler(string $class, string $method, ClassIndex $classes): string
    {
        return $classes->composedMethod($class, $method) === null ? self::INVOKE : $method;
    }

    /**
     * @return list<string> the `to...()` methods the class has, its own and those it takes
     *                      from its traits and parents in the project
     */
    private function channelMethods(string $class, ClassIndex $classes): array
    {
        $methods = array_merge(...array_map(static fn(ClassInfo $part): array => array_keys($part->methods), $classes->parts($class)));

        return array_values(array_unique(array_filter($methods, static fn(string $method): bool => preg_match(self::CHANNEL_METHOD, $method) === 1)));
    }

    /**
     * @return list<string> the methods that resolve the resource, with those of a JSON:API
     *                      resource
     */
    private function resolvingMethods(string $class, ClassIndex $classes): array
    {
        return [...self::RESOLVING_METHODS, ...($this->roles->isJsonApiResource($class, $classes) ? self::JSON_API_METHODS : [])];
    }
}
