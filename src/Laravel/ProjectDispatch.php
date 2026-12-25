<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\BuildableClasses;
use Nexus\Php\CalledOn;
use Nexus\Php\ClassIndex;
use Nexus\Php\DispatchRuns;
use Nexus\Php\FrameworkRun;
use Nexus\Php\Handover;
use Nexus\Php\HandoverKind;
use Override;

/**
 * What Laravel runs for an object handed to it: the methods of a job, a mail or a
 * notification, with the listeners of the events Laravel fires as it sends a mail or a
 * notification, and, for an event, each listener of the class, of an interface it implements,
 * and of a wildcard that matches its name, as the event dispatcher finds them; what it runs
 * for a JSON resource code creates, when it sends it; and what it runs for the events of a
 * model code writes, its observers among the listeners.
 */
final readonly class ProjectDispatch implements DispatchRuns
{
    /**
     * What a pattern of events matches any text with, as `Str::is()` reads it.
     */
    private const string WILDCARD = '*';

    /**
     * @var array<string, list<FrameworkRun>> each event, as registered => the class and the
     *                                        method of each of its listeners
     */
    private array $listeners;

    /**
     * @var array<string, list<FrameworkRun>> the regular expression of each pattern of events
     *                                        with a wildcard, compiled once => its listeners,
     *                                        alike
     */
    private array $wildcards;

    /**
     * The observers of the models and the event classes the models fire.
     */
    private ModelEvents $models;

    /**
     * @param ProjectEvents $events the listeners the project registers and the observers of its
     *                              models, as {@see ProjectEventsReader} reads them; a closure
     *                              and a listener Nexus cannot read are left out
     * @param HandlerMethods $handlers tells the methods Laravel runs for an object and a listener
     * @param ClassRoles $roles tells whether a class that dispatches itself is an event or a job
     * @param ModelWrites $writes tells the events of a model each call that writes it fires
     * @param ApiResources $resources tells the JSON resource Laravel turns a model into
     */
    public function __construct(
        ProjectEvents $events,
        private HandlerMethods $handlers,
        private ClassRoles $roles,
        private ModelWrites $writes,
        private ApiResources $resources,
    ) {
        $byEvent = [];
        $wildcards = [];
        $this->models = $events->models;

        foreach ($events->allListeners() as $listener) {
            if ($listener->event === null || $listener->class === null) {
                continue;
            }

            $run = new FrameworkRun($listener->class, $listener->handler());

            if (str_contains($listener->event, self::WILDCARD)) {
                $wildcards[self::expression($listener->event)][] = $run;
            } else {
                // The dispatcher keys its listeners by the name as registered, so that only
                // the very name of the class, as `get_class()` gives it, finds them.
                $byEvent[$listener->event][] = $run;
            }
        }

        $this->listeners = array_map(self::distinct(...), $byEvent);
        $this->wildcards = array_map(self::distinct(...), $wildcards);
    }

    /**
     * The methods Laravel runs for the object by how it is handed over: those of a job, a mail
     * or a notification, as {@see HandlerMethods} tells them, then the listeners of each event
     * {@see HandlerMethods::firedEvents()} says Laravel fires on the way, or, for an event,
     * those that broadcast it and each of its listeners; a class that dispatches itself runs
     * as a job or fires as an event, as {@see ClassRoles::dispatchesItselfAsEvent()} tells. For
     * an object code creates, the methods Laravel runs when it sends a JSON resource, with
     * those that resolve each item a collection of resources wraps in its resource, and for
     * an object a resource's `collection()` wraps around each item, those that resolve it. A
     * model turned into a JSON resource runs what that resource runs, as
     * {@see ApiResources::toResource()} and {@see ApiResources::toResourceCollection()} tell
     * how Laravel creates it.
     */
    #[Override]
    public function runFor(string $class, HandoverKind $kind, ClassIndex $classes, BuildableClasses $built): array
    {
        $kind = $kind === HandoverKind::SelfDispatched && $this->roles->dispatchesItselfAsEvent($class, $classes) ? HandoverKind::Event : $kind;

        $own = match ($kind) {
            HandoverKind::Event => [...self::runs($class, $this->handlers->forEvent($class, $classes)), ...$this->listenerRuns($class, $classes, $built)],
            HandoverKind::Mail => self::runs($class, $this->handlers->forMail()),
            HandoverKind::Notification => self::runs($class, $this->handlers->forNotification($class, $classes)),
            // A class that dispatches itself through the bus's trait runs as a job.
            HandoverKind::Job, HandoverKind::SelfDispatched => self::runs($class, $this->handlers->forJob($class, $classes)),
            HandoverKind::Created => [...self::runs($class, $this->handlers->forResource($class, $classes)), ...$this->collectedRuns($class, $classes)],
            HandoverKind::Collected => self::runs($class, $this->handlers->forCollectedResource($class, $classes)),
            HandoverKind::ToResource => $this->createdRuns($this->resources->toResource($classes, $class), $classes, $built),
            HandoverKind::ToResourceCollection => $this->createdRuns($this->resources->toResourceCollection($classes, $class), $classes, $built),
        };
        $fired = array_map(fn(string $event): array => $this->listenerRuns($event, $classes, $built), $this->handlers->firedEvents($class, $kind, $classes));

        return self::distinct(array_merge($own, ...$fired));
    }

    /**
     * The methods Laravel runs on what a method returns, as
     * {@see HandlerMethods::onReturned()} tells them.
     */
    #[Override]
    public function onReturned(string $class, string $method, ClassIndex $classes): array
    {
        return $this->handlers->onReturned($class, $method, $classes);
    }

    /**
     * The methods Laravel runs as code writes a model: for each event of the model the call
     * fires, as {@see ModelWrites} tells them, what the event class the model maps the event to
     * runs, then each listener of the name the event is dispatched under, as
     * Model::fireModelEvent() fires them: the closures the model registers for the event as it
     * boots, then the other listeners, the observers of the model among them.
     */
    #[Override]
    public function onCalled(string $class, string $method, CalledOn $on, ClassIndex $classes, BuildableClasses $built): array
    {
        $events = $this->writes->events($method, $on);

        if ($events === [] || ! $this->models->firesEvents($class)) {
            return [];
        }

        $runs = array_map(fn(string $event): array => [
            ...$this->eventClassRuns($class, $event, $classes, $built),
            ...$this->closureRuns($class, $event, $classes),
            ...$this->listenerRuns(ModelEvents::name($event, $class), $classes, $built),
        ], $events);

        return self::distinct(array_merge(...$runs));
    }

    /**
     * @return list<FrameworkRun> the methods that resolve the resource a collection of
     *                            resources wraps each item in, as
     *                            {@see ClassRoles::collectedResource()} tells it; none for
     *                            another class
     */
    private function collectedRuns(string $class, ClassIndex $classes): array
    {
        $collected = $this->roles->collectedResource($class, $classes);

        return $collected === null ? [] : self::runs($collected, $this->handlers->forCollectedResource($collected, $classes));
    }

    /**
     * @param Handover|null $created the JSON resource Laravel creates for a model, and how
     *
     * @return list<FrameworkRun> what Laravel runs for the resource; none without one
     */
    private function createdRuns(?Handover $created, ClassIndex $classes, BuildableClasses $built): array
    {
        return $created === null ? [] : $this->runFor($created->object, $created->kind, $classes, $built);
    }

    /**
     * @return list<FrameworkRun> what the class the model fires for its event runs, as an
     *                            event; none when the model maps the event to no class
     */
    private function eventClassRuns(string $model, string $event, ClassIndex $classes, BuildableClasses $built): array
    {
        $class = $this->models->eventClass($model, $event);

        return $class === null ? [] : $this->runFor($class, HandoverKind::Event, $classes, $built);
    }

    /**
     * @return list<FrameworkRun> the closures each boot method of the model registers for its
     *                            event, as {@see ModelEvents::bootMethods()} tells them
     */
    private function closureRuns(string $model, string $event, ClassIndex $classes): array
    {
        return array_map(static fn(string $method): FrameworkRun => new FrameworkRun($model, $method, $event), ModelEvents::bootMethods($model, $classes));
    }

    /**
     * @return list<FrameworkRun> the methods each listener of the event runs, in each class the
     *                            service container may build for it, as the dispatcher asks
     *                            the container for a listener
     */
    private function listenerRuns(string $event, ClassIndex $classes, BuildableClasses $built): array
    {
        $runs = [];

        foreach ($this->listenersOf($event, $classes) as $listener) {
            foreach ($built->classesOf($listener->class) as $class) {
                array_push($runs, ...self::runs($class, $this->handlers->forListener($class, $listener->method, $classes)));
            }
        }

        return $runs;
    }

    /**
     * @return list<FrameworkRun> the class and the method of each listener of the event, as
     *                            `Dispatcher::getListeners()` finds them: those of the class
     *                            and of each wildcard that matches its name, then those of
     *                            each interface it implements
     */
    private function listenersOf(string $event, ClassIndex $classes): array
    {
        $matching = array_filter($this->wildcards, static fn(string $expression): bool => preg_match($expression, $event) === 1, ARRAY_FILTER_USE_KEY);
        $interfaces = array_map(fn(string $interface): array => $this->listeners[$interface] ?? [], $classes->implemented($event));

        return self::distinct(array_merge($this->listeners[$event] ?? [], ...array_values($matching), ...$interfaces));
    }

    /**
     * @return string the regular expression that matches an event as `Str::is()` matches it
     *                against the pattern: `*` stands for any text
     */
    private static function expression(string $pattern): string
    {
        $expression = str_replace('\\' . self::WILDCARD, '.*', preg_quote($pattern, '#'));

        return "#^{$expression}\\z#u";
    }

    /**
     * @param list<string> $methods
     *
     * @return list<FrameworkRun> the methods of the class
     */
    private static function runs(string $class, array $methods): array
    {
        return array_map(static fn(string $method): FrameworkRun => new FrameworkRun($class, $method), $methods);
    }

    /**
     * @param array<FrameworkRun> $runs
     *
     * @return list<FrameworkRun> each class and method once, in order
     */
    private static function distinct(array $runs): array
    {
        $distinct = [];

        foreach ($runs as $run) {
            $distinct[$run->key()] ??= $run;
        }

        return array_values($distinct);
    }
}
