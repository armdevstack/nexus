<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;

/**
 * Reads the listeners a class registers with Laravel's event dispatcher: a service provider's
 * `$listen` and `$subscribe`, `listen()` and `subscribe()` on the dispatcher, as
 * {@see EventDispatcher} finds it, and the map a subscriber's `subscribe()` returns. A listener is written as a
 * class, `Listener::class . '@method'`, `'Listener@method'`, `[Listener::class, 'method']`, or
 * a closure, also wrapped in `queueable()`, whose typed first parameter names the event when
 * no event is given.
 */
final readonly class EventRegistrations
{
    private const string LISTEN = 'listen';

    /**
     * The function that wraps a closure to run it on the queue, lowercase once resolved.
     */
    private const array QUEUEABLE = ['illuminate\events\queueable', 'queueable'];

    private const string SUBSCRIBE = 'subscribe';

    /**
     * The separator of a class and its method in a listener written as a string.
     */
    private const string METHOD_SEPARATOR = '@';

    /**
     * @param EventDispatcher $dispatcher tells the calls code makes on the event dispatcher
     */
    public function __construct(
        private EventDispatcher $dispatcher,
    ) {}

    /**
     * @param string $class the class the declaration declares, which `self` and `static` name
     * @param string $file relative to the project root
     *
     * @return list<EventListener> the listeners its `$listen` and its `listen()` calls register
     */
    public function listeners(ClassLike $declaration, string $class, string $file): array
    {
        $listeners = [];
        $listen = Ast::propertyValue($declaration, self::LISTEN);

        foreach ($listen instanceof Array_ ? $listen->items : [] as $item) {
            array_push($listeners, ...$this->each($this->events($item->key), self::wrapped($item->value), fn(?string $event, Expr $spec): EventListener => $this->listener($event, $spec, $class, $this->at($file, $spec)), $this->at($file, $item)));
        }

        foreach ($this->calls($declaration, self::LISTEN) as $call) {
            array_push($listeners, ...$this->listenCall($call, $class, $file));
        }

        return $listeners;
    }

    /**
     * @return list<EventSubscriber> each subscriber its `$subscribe` and its `subscribe()` calls
     *                               register
     */
    public function subscribers(ClassLike $declaration, string $class, string $file): array
    {
        $subscribe = Ast::propertyValue($declaration, self::SUBSCRIBE);
        $written = [
            ...array_map(static fn(ArrayItem $item): Expr => $item->value, $subscribe instanceof Array_ ? $subscribe->items : []),
            ...array_filter(array_map(static fn(MethodCall|StaticCall $call): ?Expr => Ast::argument($call, 0, 'subscriber'), $this->calls($declaration, self::SUBSCRIBE))),
        ];

        return array_values(array_map(fn(Expr $subscriber): EventSubscriber => new EventSubscriber($this->className($subscriber, $class), $this->at($file, $subscriber)), $written));
    }

    /**
     * @param string $file relative to the project root
     *
     * @return array<string, SourceLocation> each of `$listen` and `$subscribe` the declaration
     *                                       gives a value Nexus cannot read as a list, such as
     *                                       a constant of another class => where
     */
    public function unreadLists(ClassLike $declaration, string $file): array
    {
        return array_map(static fn(int $line): SourceLocation => new SourceLocation($file, $line), Ast::unreadArrays($declaration, [self::LISTEN, self::SUBSCRIBE]));
    }

    /**
     * @param string $subscriber the class whose `subscribe()` it is: a string that names one of
     *                           its methods is that method, as the dispatcher reads it
     *
     * @return list<EventListener>|null the listeners the map `subscribe()` returns registers;
     *                                  null when it returns something else than a map
     */
    public function subscribed(ClassMethod $subscribe, string $subscriber, string $file, ClassIndex $classes): ?array
    {
        $returned = Ast::returnedAtEnd($subscribe);

        if ($returned === null && Ast::ownReturns($subscribe) === []) {
            return [];
        }

        if (! $returned instanceof Array_) {
            return null;
        }

        $listeners = [];

        foreach ($returned->items as $item) {
            array_push($listeners, ...$this->each($this->events($item->key), self::wrapped($item->value), fn(?string $event, Expr $spec): EventListener => $this->subscribedListener($event, $spec, $subscriber, $classes, $this->at($file, $spec)), $this->at($file, $item)));
        }

        return $listeners;
    }

    /**
     * @param list<string>|null $events null for events Nexus cannot read, such as those a
     *                                  spread adds
     * @param array<Expr> $specs
     * @param callable(string|null, Expr): EventListener $listener
     * @param SourceLocation $registration where the events and the listeners are registered
     *
     * @return list<EventListener> one for each event and each listener; one unread
     *                             registration, whatever its listeners, for events Nexus
     *                             cannot read
     */
    private function each(?array $events, array $specs, callable $listener, SourceLocation $registration): array
    {
        if ($events === null) {
            return [self::unread($registration)];
        }

        $listeners = [];

        foreach ($events as $event) {
            array_push($listeners, ...array_values(array_map(static fn(Expr $spec): EventListener => $listener($event, $spec), $specs)));
        }

        return $listeners;
    }

    /**
     * A registration whose events and listeners Nexus cannot read, as a listener of neither.
     */
    private static function unread(SourceLocation $location): EventListener
    {
        return new EventListener(null, null, null, $location);
    }

    private function subscribedListener(?string $event, Expr $spec, string $subscriber, ClassIndex $classes, SourceLocation $location): EventListener
    {
        $method = Ast::string($spec);

        return $method !== null && $classes->composedMethod($subscriber, $method) !== null
            ? new EventListener($event, $subscriber, $method, $location)
            : $this->listener($event, $spec, $subscriber, $location);
    }

    /**
     * @return list<EventListener> the listeners one `listen()` call registers, one per event
     */
    private function listenCall(MethodCall|StaticCall $call, string $class, string $file): array
    {
        $events = Ast::argument($call, 0, 'events');
        $listener = Ast::argument($call, 1, 'listener');
        $location = new SourceLocation($file, $call->getStartLine());
        $closure = $this->closure($events);

        // listen(function (OrderShipped $event) { ... }) names the event by the closure.
        if ($listener === null && $closure !== null) {
            return array_map(static fn(string $event): EventListener => new EventListener(ltrim($event, '\\'), null, null, $location, isClosure: true), Ast::typeNames($closure->params[0]->type ?? null));
        }

        // A listener Nexus cannot see, as one spread into the call, leaves the call unread.
        return $listener === null
            ? [self::unread($location)]
            : $this->each($this->events($events), [$listener], fn(?string $event, Expr $spec): EventListener => $this->listener($event, $spec, $class, $location), $location);
    }

    /**
     * @param string|null $event null for one Nexus cannot read
     */
    private function listener(?string $event, Expr $spec, string $class, SourceLocation $location): EventListener
    {
        if ($this->closure($spec) !== null) {
            return new EventListener($event, null, null, $location, isClosure: true);
        }

        [$listener, $method] = $this->callable($spec, $class) ?? [null, null];

        return new EventListener($event, $listener, $method, $location);
    }

    /**
     * @return Closure|ArrowFunction|null the closure the expression is, or wraps in
     *                                    `queueable()`
     */
    private function closure(?Expr $expression): Closure|ArrowFunction|null
    {
        $queued = $expression instanceof FuncCall && $expression->name instanceof Name && in_array($expression->name->toLowerString(), self::QUEUEABLE, true);
        $closure = $queued ? Ast::argument($expression, 0, 'closure') : $expression;

        return $closure instanceof Closure || $closure instanceof ArrowFunction ? $closure : null;
    }

    /**
     * @return array{string, string|null}|null the class and the method of a listener written
     *                                         as a class, a string or a pair; null for one
     *                                         Nexus cannot read
     */
    private function callable(Expr $spec, string $class): ?array
    {
        $written = match (true) {
            $spec instanceof Array_ && $this->isCallable($spec) => [$this->className($spec->items[0]->value, $class), Ast::string($spec->items[1]->value)],
            $spec instanceof Concat => [$this->className($spec->left, $class), ltrim((string) Ast::string($spec->right), self::METHOD_SEPARATOR)],
            default => $this->split($this->className($spec, $class)),
        };

        return $written[0] === null || $written[1] === '' ? null : [$written[0], $written[1]];
    }

    /**
     * @return array{string|null, string|null} a class written as `Listener@method`, split
     */
    private function split(?string $written): array
    {
        if ($written === null || ! str_contains($written, self::METHOD_SEPARATOR)) {
            return [$written, null];
        }

        [$class, $method] = explode(self::METHOD_SEPARATOR, $written, 2);

        return [$class, $method];
    }

    /**
     * Whether the array is a class and a method, `[Listener::class, 'handle']`.
     */
    private function isCallable(Array_ $array): bool
    {
        $method = count($array->items) === 2 && $array->items[0]->key === null ? Ast::string($array->items[1]->value) : null;

        // A method has no backslash; a second class has, as in a list of two listeners.
        return $method !== null && ! str_contains($method, '\\') && $this->className($array->items[0]->value, '') !== null;
    }

    /**
     * @return list<string>|null the events a key or an argument names: a class, a name, or a list
     *                           of them; null for one Nexus cannot read
     */
    private function events(?Expr $events): ?array
    {
        if ($events instanceof Array_) {
            $names = array_map(fn(ArrayItem $item): ?array => $this->events($item->value), $events->items);

            return in_array(null, $names, true) ? null : array_merge(...$names);
        }

        // A name written with a leading backslash is kept so: the dispatcher never fires it.
        $name = Ast::className($events) ?? Ast::string($events);

        return $name === null ? null : [$name];
    }

    /**
     * @param string $class the class `self` and `static` name
     *
     * @return string|null a class written as `Listener::class` or as a string
     */
    private function className(Expr $expression, string $class): ?string
    {
        $name = Ast::className($expression) ?? Ast::string($expression);

        return match (true) {
            $name === null => null,
            in_array(strtolower($name), ['self', 'static'], true) => $class,
            default => ltrim($name, '\\'),
        };
    }

    /**
     * @return list<MethodCall|StaticCall> the calls of the method on the event dispatcher
     */
    private function calls(ClassLike $declaration, string $method): array
    {
        return $this->dispatcher->callsIn($declaration, $method);
    }

    private function at(string $file, Node $node): SourceLocation
    {
        return new SourceLocation($file, $node->getStartLine());
    }

    /**
     * @return list<Expr> the listeners an event maps to, as Laravel wraps them in a list with
     *                    `Arr::wrap()`: each item of a list, or the one written alone
     */
    private static function wrapped(Expr $listeners): array
    {
        return $listeners instanceof Array_ ? array_values(array_map(static fn(ArrayItem $listener): Expr => $listener->value, $listeners->items)) : [$listeners];
    }
}
