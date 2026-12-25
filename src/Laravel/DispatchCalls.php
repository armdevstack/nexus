<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\Dispatches;
use Nexus\Php\Handover;
use Nexus\Php\HandoverKind;
use Nexus\Php\ScopeFetches;
use Override;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;

/**
 * The ways Laravel offers to hand it a job, a mail, a notification or an event, whose methods
 * it then runs: the `dispatch()`, `dispatch_sync()`, `event()` and `broadcast()` helpers, the
 * `Bus`, `Queue`, `Event`, `Mail` and `Notification` facades, a mail sent through
 * `Mail::to()`, `notify()` on a notifiable, `dispatch()` on a controller, the static
 * `dispatch()` of a job or an event class itself, and the jobs chained after another; and the
 * objects code creates, with `new` or the static `make()` or `collection()` of their class,
 * which Laravel turns into JSON when it sends one that is a JSON resource, and the models
 * code turns into JSON resources with `toResource()` and `toResourceCollection()`.
 */
final readonly class DispatchCalls implements Dispatches
{
    /**
     * The helpers that hand over the object they are given => the position and the name of
     * the parameter, and how the object is handed over.
     */
    private const array FUNCTIONS = [
        'dispatch' => [0, 'job', HandoverKind::Job],
        'dispatch_sync' => [0, 'job', HandoverKind::Job],
        'event' => [0, 'event', HandoverKind::Event],
        'broadcast' => [0, 'event', HandoverKind::Event],
    ];

    /**
     * Each facade, by the names it is written by once resolved, lowercase => the methods that
     * hand over an object, lowercase => the position and the name of the parameter, and how
     * the object is handed over. `chain()`, `batch()` and `bulk()` of the bus and `bulk()` of
     * the queue are given a list of jobs.
     */
    private const array FACADES = [
        'illuminate\support\facades\bus' => self::BUS,
        'bus' => self::BUS,
        'illuminate\support\facades\queue' => self::QUEUE,
        'queue' => self::QUEUE,
        EventDispatcher::FACADE => self::EVENT,
        EventDispatcher::ALIAS => self::EVENT,
        'illuminate\support\facades\mail' => self::MAILER,
        'mail' => self::MAILER,
        'illuminate\support\facades\notification' => self::NOTIFICATIONS,
        'notification' => self::NOTIFICATIONS,
    ];

    private const array BUS = [
        'dispatch' => [0, 'command', HandoverKind::Job],
        'dispatchsync' => [0, 'command', HandoverKind::Job],
        'dispatchnow' => [0, 'command', HandoverKind::Job],
        'dispatchafterresponse' => [0, 'command', HandoverKind::Job],
        'dispatchtoqueue' => [0, 'command', HandoverKind::Job],
        'chain' => [0, 'jobs', HandoverKind::Job],
        'batch' => [0, 'jobs', HandoverKind::Job],
        'bulk' => [0, 'jobs', HandoverKind::Job],
    ];

    private const array QUEUE = [
        'push' => [0, 'job', HandoverKind::Job],
        'pushon' => [1, 'job', HandoverKind::Job],
        'later' => [1, 'job', HandoverKind::Job],
        'lateron' => [2, 'job', HandoverKind::Job],
        'bulk' => [0, 'jobs', HandoverKind::Job],
    ];

    private const array EVENT = ['dispatch' => [0, 'event', HandoverKind::Event], 'until' => [0, 'event', HandoverKind::Event]];

    /**
     * The methods of the mailer, and of the pending mail `Mail::to()` starts, that send a mail.
     */
    private const array MAILER = [
        'send' => [0, 'view', HandoverKind::Mail],
        'sendnow' => [0, 'mailable', HandoverKind::Mail],
        'queue' => [0, 'view', HandoverKind::Mail],
        'later' => [1, 'view', HandoverKind::Mail],
    ];

    /**
     * The names the `Mail` facade is written by once resolved, lowercase.
     */
    private const array MAIL_FACADES = ['illuminate\support\facades\mail', 'mail'];

    private const array NOTIFICATIONS = ['send' => [1, 'notification', HandoverKind::Notification], 'sendnow' => [1, 'notification', HandoverKind::Notification]];

    /**
     * The methods of a notifiable, and of the route `Notification::route()` gives, that send a
     * notification.
     */
    private const array NOTIFY = ['notify' => [0, 'instance', HandoverKind::Notification], 'notifynow' => [0, 'instance', HandoverKind::Notification]];

    /**
     * The methods of a job, and of the pending dispatch of one, that chain jobs to run after
     * it, through `Queueable`: `chain()` sets them, and a running job adds to its own chain.
     */
    private const array CHAIN = ['chain' => [0, 'chain', HandoverKind::Job], 'prependtochain' => [0, 'job', HandoverKind::Job], 'appendtochain' => [0, 'job', HandoverKind::Job]];

    /**
     * The methods a controller dispatches a job with, through `DispatchesJobs`.
     */
    private const array CONTROLLER = ['dispatch' => [0, 'job', HandoverKind::Job], 'dispatchsync' => [0, 'job', HandoverKind::Job], 'dispatchnow' => [0, 'job', HandoverKind::Job]];

    /**
     * The static methods of a job or an event class that dispatch an object of the class
     * itself, through one of the two `Dispatchable` traits, which tells whether it runs as a
     * job or fires as an event; `broadcast()` is the event's, and `withChain()` also
     * dispatches the jobs it is given.
     */
    private const array SELF_DISPATCH = ['dispatch', 'dispatchif', 'dispatchunless', 'dispatchsync', 'dispatchnow', 'dispatchafterresponse', 'withchain'];

    private const string BROADCAST = 'broadcast';

    /**
     * The static methods of `JsonResource` that create an object of the class itself, or a
     * collection that wraps each item in one, lowercase => how the object is created.
     */
    private const array CREATIONS = ['make' => HandoverKind::Created, 'collection' => HandoverKind::Collected];

    private const string WITH_CHAIN = 'withchain';

    /**
     * Reads the objects created with `new` and the variables a call hands over, also from a
     * list of them, and through calls made on a new object, such as `(new Job())->onQueue()`;
     * the object `new` creates of a class it names; and the models a call turns into JSON
     * resources, as the scope tells them.
     */
    #[Override]
    public function dispatched(Expr $call, ScopeFetches $fetches): array
    {
        $handovers = [];

        foreach ($this->handed($call, $fetches) as [$argument, $kind]) {
            foreach ($this->objects($argument) as $object) {
                $handover = new Handover($object, $kind);
                $handovers[$handover->key()] ??= $handover;
            }
        }

        return array_values($handovers);
    }

    /**
     * @return list<array{Expr, HandoverKind}> each argument the call hands over, with how
     */
    private function handed(Expr $call, ScopeFetches $fetches): array
    {
        return match (true) {
            $call instanceof New_ => $call->class instanceof Name && ! $call->class->isSpecialClassName() ? [[$call, HandoverKind::Created]] : [],
            $call instanceof FuncCall => $this->handedTo($call, self::FUNCTIONS, $call->name instanceof Name ? $call->name->toLowerString() : null),
            $call instanceof StaticCall => $this->staticCall($call),
            $call instanceof MethodCall || $call instanceof NullsafeMethodCall => $this->methodCall($call, $fetches),
            default => [],
        };
    }

    /**
     * @return list<array{Expr, HandoverKind}> what a static call hands over: the argument of a
     *                                         facade method, or an object of the class itself;
     *                                         or what it creates of the class, for `make()` or
     *                                         `collection()`
     */
    private function staticCall(StaticCall $call): array
    {
        $class = $call->class instanceof Name ? $call->class->toLowerString() : null;
        $method = strtolower(Ast::methodName($call) ?? '');

        if (isset(self::FACADES[$class])) {
            return $this->handedTo($call, self::FACADES[$class], $method);
        }

        // `static::make()` creates an object of the class whose code runs, which a call does
        // not name.
        if (isset(self::CREATIONS[$method]) && $call->class instanceof Name && ! $call->class->isSpecialClassName()) {
            return [[new New_($call->class), self::CREATIONS[$method]]];
        }

        if (! $call->class instanceof Name || ($method !== self::BROADCAST && ! in_array($method, self::SELF_DISPATCH, true))) {
            return [];
        }

        $itself = [new New_($call->class), $method === self::BROADCAST ? HandoverKind::Event : HandoverKind::SelfDispatched];
        $chain = $method === self::WITH_CHAIN ? Ast::argument($call, 0, 'chain') : null;

        return $chain === null ? [$itself] : [$itself, [$chain, HandoverKind::Job]];
    }

    /**
     * @return list<array{Expr, HandoverKind}> what a method call hands over: a notification, a
     *                                         mail sent from the `Mail` facade, the jobs
     *                                         chained after a job, a JSON resource a model or
     *                                         a collection is turned into, or a job a
     *                                         controller dispatches
     */
    private function methodCall(MethodCall|NullsafeMethodCall $call, ScopeFetches $fetches): array
    {
        $method = strtolower(Ast::methodName($call) ?? '');

        return match (true) {
            isset(self::NOTIFY[$method]) => $this->handedTo($call, self::NOTIFY, $method),
            isset(self::MAILER[$method]) && $this->startsAtMailFacade($call) => $this->handedTo($call, self::MAILER, $method),
            isset(self::CHAIN[$method]) => $this->handedTo($call, self::CHAIN, $method),
            ResourceTransforms::collects($call) !== null => $this->transformed($call, $fetches),
            $call->var instanceof Variable && $call->var->name === 'this' => $this->handedTo($call, self::CONTROLLER, $method),
            default => [],
        };
    }

    /**
     * @param array<string, array{int, string, HandoverKind}> $methods
     *
     * @return list<array{Expr, HandoverKind}> the argument the method hands over, with how;
     *                                         none for another method
     */
    private function handedTo(FuncCall|StaticCall|MethodCall|NullsafeMethodCall $call, array $methods, ?string $method): array
    {
        if (! isset($methods[$method])) {
            return [];
        }

        [$position, $name, $kind] = $methods[$method];
        $argument = Ast::argument($call, $position, $name);

        return $argument === null ? [] : [[$argument, $kind]];
    }

    /**
     * @return list<array{Expr, HandoverKind}> the resource a `toResource()` or a
     *                                         `toResourceCollection()` names, as the `make()` or
     *                                         the `collection()` of its class creates it, as in
     *                                         `$post->toResource(PostSummary::class)`; or, given
     *                                         none, the models the scope tells the call is made
     *                                         on, else the variable it is made on, for Laravel to
     *                                         pick the resource; none for a resource the source
     *                                         does not spell out
     */
    private function transformed(MethodCall|NullsafeMethodCall $call, ScopeFetches $fetches): array
    {
        $collects = ResourceTransforms::collects($call) === true;

        if (ResourceTransforms::argument($call) !== null) {
            $resource = ResourceTransforms::given($call);

            return $resource === null ? [] : [[new New_(new FullyQualified($resource)), $collects ? HandoverKind::Collected : HandoverKind::Created]];
        }

        $model = $fetches->held($call->var);

        return [[$model === null ? $call->var : new New_(new FullyQualified($model)), $collects ? HandoverKind::ToResourceCollection : HandoverKind::ToResource]];
    }

    /**
     * Whether the chain of calls the call ends starts at the `Mail` facade, as in
     * `Mail::to($user)->send()`.
     */
    private function startsAtMailFacade(MethodCall|NullsafeMethodCall $call): bool
    {
        $receiver = $call->var;

        while ($receiver instanceof MethodCall || $receiver instanceof NullsafeMethodCall) {
            $receiver = $receiver->var;
        }

        return $receiver instanceof StaticCall && $receiver->class instanceof Name && in_array($receiver->class->toLowerString(), self::MAIL_FACADES, true);
    }

    /**
     * @return list<string> the objects the argument stands for, as a call site names its target
     */
    private function objects(Expr $argument): array
    {
        return match (true) {
            $argument instanceof New_ => $argument->class instanceof Name ? [$argument->class->toString()] : [],
            $argument instanceof Variable => is_string($argument->name) ? ["\${$argument->name}"] : [],
            $argument instanceof Array_ => array_merge(...array_map(fn(?ArrayItem $item): array => $item === null ? [] : $this->objects($item->value), $argument->items)),
            $argument instanceof MethodCall || $argument instanceof NullsafeMethodCall => $argument->var instanceof New_ || $argument->var instanceof MethodCall ? $this->objects($argument->var) : [],
            default => [],
        };
    }
}
