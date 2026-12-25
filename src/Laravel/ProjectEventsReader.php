<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Diagnostics\DiagnosticScope;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\ClassSource;
use Nexus\Project\Project;
use PhpParser\Node\Stmt\ClassLike;

/**
 * Reads once the listeners Laravel runs for the events of the project: those its classes
 * register, its service providers and subscribers among them, those Laravel discovers, and
 * the observers of its models.
 */
final readonly class ProjectEventsReader
{
    /**
     * What a file must spell to be worth parsing for registrations.
     */
    private const string REGISTRATION_MENTIONS = '/\$(?:listen|subscribe)\b|(?:->|::)\s*(?:listen|subscribe)\s*\(/i';

    private const string SUBSCRIBE = 'subscribe';

    /**
     * @param ClassSource $source reads the declarations of the classes
     * @param EventRegistrations $registrations finds the listeners and subscribers a class registers
     * @param EventDiscoveryPaths $discovery tells where Laravel discovers listeners
     * @param DiscoveredListeners $discovered finds the listeners it discovers there
     * @param ModelEventsReader $models reads the observers of the models and the event
     *                                  classes the models fire
     */
    public function __construct(
        private ClassSource $source,
        private EventRegistrations $registrations,
        private EventDiscoveryPaths $discovery,
        private DiscoveredListeners $discovered,
        private ModelEventsReader $models,
    ) {}

    /**
     * Notes a listener whose event or class Nexus cannot read, a list of listeners or of
     * subscribers it cannot read, a subscriber it cannot read or whose map of listeners it
     * cannot read, and a directory of discovery it cannot read: what they register is not
     * followed. A closure is not followed either, and goes without a note, as the README says.
     * Notes as well what {@see ModelEventsReader} cannot read of the models.
     */
    public function read(ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): ProjectEvents
    {
        $listeners = [];
        $subscribers = [];

        foreach ($classes->all() as $class) {
            foreach ($classes->composition($class) as $part) {
                [$registered, $subscribing] = $this->registeredIn($part, $class->name, $project, $diagnostics);
                array_push($listeners, ...$registered);
                array_push($subscribers, ...$subscribing);
            }
        }

        foreach ($subscribers as $subscriber) {
            array_push($listeners, ...$this->subscribed($subscriber, $classes, $project, $diagnostics));
        }

        $discovery = $this->discovery->read($classes, $project);
        array_push($listeners, ...$this->discovered->in($discovery, $classes, $project, $diagnostics));

        foreach ($discovery->unread as $location) {
            $diagnostics->notice('Cannot read a directory Laravel discovers listeners in, or whether it discovers them; the listeners there are not followed.', $location);
        }

        foreach ($discovery->directories === [] ? [] : $discovery->guessers as $location) {
            $diagnostics->notice('Laravel guesses the class of each file it discovers listeners in as this sets, which Nexus does not read; each class there is taken as discovered.', $location);
        }

        // A trait two classes use registers its listeners for each of them, alike unless they
        // name the class.
        $distinct = [];

        foreach ($listeners as $listener) {
            $distinct[$listener->key()] ??= $listener;
        }

        foreach ($distinct as $listener) {
            $this->noteUnread($listener, $diagnostics);
        }

        return new ProjectEvents(array_values($distinct), $this->models->read($classes, $project, $diagnostics));
    }

    /**
     * The listeners and the subscribers the part registers; notes a `$listen` or a
     * `$subscribe` of it that Nexus cannot read as a list.
     *
     * @param ClassInfo $part the class, or a trait it uses, whose code registers listeners
     * @param string $class the class, which `self` and `static` name in the part
     *
     * @return array{list<EventListener>, list<EventSubscriber>}
     */
    private function registeredIn(ClassInfo $part, string $class, Project $project, DiagnosticScope $diagnostics): array
    {
        $declaration = $this->registering($part, $project);
        $file = $part->location->file;

        if ($declaration === null) {
            return [[], []];
        }

        foreach ($this->registrations->unreadLists($declaration, $file) as $property => $location) {
            $diagnostics->notice("Cannot read what \${$property} lists; the listeners it registers are not followed.", $location);
        }

        return [$this->registrations->listeners($declaration, $class, $file), $this->registrations->subscribers($declaration, $class, $file)];
    }

    /**
     * @return ClassLike|null the declaration of the class when its file spells a registration
     */
    private function registering(ClassInfo $class, Project $project): ?ClassLike
    {
        return $this->source->declarationMentioning($project, $class, self::REGISTRATION_MENTIONS);
    }

    /**
     * @return list<EventListener> the listeners the map its `subscribe()` returns registers;
     *                             none for a subscriber outside the project, or one Nexus
     *                             cannot read, which is noted
     */
    private function subscribed(EventSubscriber $registered, ClassIndex $classes, Project $project, DiagnosticScope $diagnostics): array
    {
        $subscriber = $registered->class;

        if ($subscriber === null) {
            $diagnostics->notice('Cannot read the subscriber this registers; its listeners are not followed.', $registered->location);

            return [];
        }

        $owner = $classes->declaringPart($subscriber, self::SUBSCRIBE);
        $method = $owner === null ? null : $this->source->method($project, $owner, self::SUBSCRIBE);
        $listeners = $owner === null || $method === null ? [] : $this->registrations->subscribed($method, $subscriber, $owner->location->file, $classes);

        if ($listeners === null) {
            $diagnostics->notice("Cannot read the listeners the subscriber {$subscriber} maps to events; they are not followed.", $owner->methodLocation(self::SUBSCRIBE));
        }

        return $listeners ?? [];
    }

    private function noteUnread(EventListener $listener, DiagnosticScope $diagnostics): void
    {
        $message = match (true) {
            $listener->event === null => 'Cannot read the event this registers listeners for; they are not followed.',
            $listener->class === null && ! $listener->isClosure => "Cannot read the listener registered for {$listener->event}; it is not followed.",
            default => null,
        };

        if ($message !== null) {
            $diagnostics->notice($message, $listener->location);
        }
    }
}
