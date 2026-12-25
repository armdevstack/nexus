<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\Ast;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassInfo;
use Nexus\Php\PropertyInfo;

/**
 * Tells what Laravel takes a class of the project for, by the classes it extends, the
 * interfaces it implements and the traits it uses: a job, a mail, a notification, an event it
 * broadcasts, work the queue runs, a component Blade or Livewire renders, or a JSON resource
 * and the resource a collection of them wraps its items in.
 */
final readonly class ClassRoles
{
    /**
     * The notification of the framework that sends the link to reset a password, lowercase.
     */
    public const string RESET_PASSWORD = 'illuminate\auth\notifications\resetpassword';

    /**
     * The notification of the framework that sends the link to verify an email address,
     * lowercase.
     */
    public const string VERIFY_EMAIL = 'illuminate\auth\notifications\verifyemail';

    /**
     * The notifications of the framework a class of the project may extend, lowercase: they
     * extend `Notification`, which Nexus does not see past a class outside the project.
     */
    private const array FRAMEWORK_NOTIFICATIONS = [self::RESET_PASSWORD, self::VERIFY_EMAIL];

    private const string MAILABLE = 'illuminate\mail\mailable';

    private const string NOTIFICATION = 'illuminate\notifications\notification';

    /**
     * The class every component Blade renders through a class extends, lowercase.
     */
    private const string BLADE_COMPONENT = 'illuminate\view\component';

    /**
     * The class every Livewire component extends, lowercase.
     */
    private const string LIVEWIRE_COMPONENT = 'livewire\component';

    /**
     * The interfaces that queue a job or a listener, lowercase.
     */
    private const array QUEUES = ['illuminate\contracts\queue\shouldqueue', 'illuminate\contracts\queue\shouldqueueaftercommit'];

    /**
     * The interfaces that make Laravel broadcast an event, lowercase.
     */
    private const array BROADCASTS = ['illuminate\contracts\broadcasting\shouldbroadcast', 'illuminate\contracts\broadcasting\shouldbroadcastnow'];

    /**
     * The trait that lets an event fire itself, lowercase.
     */
    private const string EVENT_DISPATCHABLE = 'illuminate\foundation\events\dispatchable';

    /**
     * The traits that let a job dispatch itself or be queued, lowercase.
     */
    private const array JOB_TRAITS = ['illuminate\foundation\bus\dispatchable', 'illuminate\foundation\queue\queueable', 'illuminate\bus\queueable'];

    /**
     * The methods the bus runs a job with, the one it prefers first.
     */
    private const array JOB_HANDLERS = ['handle', '__invoke'];

    private const string JSON_RESOURCE = 'illuminate\http\resources\json\jsonresource';

    private const string JSON_API_RESOURCE = 'illuminate\http\resources\jsonapi\jsonapiresource';

    /**
     * The collections of JSON resources of the framework a class may extend, lowercase, the
     * anonymous ones of `collection()` among them.
     */
    private const array RESOURCE_COLLECTIONS = [
        'illuminate\http\resources\json\resourcecollection',
        'illuminate\http\resources\json\anonymousresourcecollection',
        'illuminate\http\resources\jsonapi\anonymousresourcecollection',
    ];

    /**
     * The attribute that names the resource a collection wraps its items in.
     */
    private const string COLLECTS = 'Illuminate\Http\Resources\Attributes\Collects';

    /**
     * The property that names the resource a collection wraps its items in.
     */
    private const string COLLECTS_PROPERTY = 'collects';

    /**
     * The end of the name of a collection that names the resource it wraps its items in.
     */
    private const string COLLECTION = 'Collection';

    /**
     * What stands in place of that end in the name of the resource, the one Laravel tries
     * first.
     */
    private const array COLLECTED_ENDS = ['', 'Resource'];

    /**
     * Whether Laravel runs the class as a job: a concrete class of the project with `handle()`
     * or `__invoke()` that the queue takes, as `ShouldQueue` says, or that the bus dispatches,
     * as its `Dispatchable` or `Queueable` traits let it; a mail and a notification, which
     * Laravel queues on their own terms, are not jobs.
     */
    public function isJob(string $class, ClassIndex $classes): bool
    {
        $info = $classes->find($class);

        return $info !== null
            && ! $info->isAbstract
            && ! $this->isMail($class, $classes)
            && ! $this->isNotification($class, $classes)
            && ($this->isQueued($class, $classes) || array_intersect($this->traits($class, $classes), self::JOB_TRAITS) !== [])
            && $classes->availableMethods($class, self::JOB_HANDLERS) !== [];
    }

    /**
     * Whether the class extends Laravel's `Mailable`.
     */
    public function isMail(string $class, ClassIndex $classes): bool
    {
        return in_array(self::MAILABLE, $this->ancestors($class, $classes), true);
    }

    /**
     * Whether the class extends Laravel's `Notification`, itself or through a notification of
     * the framework, such as `ResetPassword`.
     */
    public function isNotification(string $class, ClassIndex $classes): bool
    {
        return in_array(self::NOTIFICATION, $this->ancestors($class, $classes), true) || $this->frameworkNotification($class, $classes) !== null;
    }

    /**
     * @return string|null the notification of the framework the class extends, lowercase, as
     *                     {@see RESET_PASSWORD} and {@see VERIFY_EMAIL} name them; null for
     *                     none
     */
    public function frameworkNotification(string $class, ClassIndex $classes): ?string
    {
        return array_values(array_intersect($this->ancestors($class, $classes), self::FRAMEWORK_NOTIFICATIONS))[0] ?? null;
    }

    /**
     * Whether the class tells the queue to run it, as `ShouldQueue` does.
     */
    public function isQueued(string $class, ClassIndex $classes): bool
    {
        return $this->implementsAny($class, self::QUEUES, $classes);
    }

    /**
     * Whether the class is an event Laravel broadcasts, as `ShouldBroadcast` says.
     */
    public function isBroadcast(string $class, ClassIndex $classes): bool
    {
        return $this->implementsAny($class, self::BROADCASTS, $classes);
    }

    /**
     * Whether the queue may run the class, or a mail or a notification sends it through the
     * queue, so that its `middleware()` counts.
     */
    public function isQueuedWork(string $class, ClassIndex $classes): bool
    {
        return $this->isJob($class, $classes)
            || $this->isQueued($class, $classes)
            || $this->isBroadcast($class, $classes)
            || $this->isMail($class, $classes)
            || $this->isNotification($class, $classes);
    }

    /**
     * Whether Blade renders the class as a component, for a tag such as `<x-alert>` or
     * `@component()`: a concrete class that extends Laravel's `Component`, as `resolve()`,
     * which builds it, needs.
     */
    public function isBladeComponent(string $class, ClassIndex $classes): bool
    {
        return $this->isConcrete($class, $classes) && in_array(self::BLADE_COMPONENT, $this->ancestors($class, $classes), true);
    }

    /**
     * Whether Livewire renders the class as a component, for a tag such as `<livewire:counter>`,
     * `@livewire()` or a route to the class: a concrete class that extends Livewire's
     * `Component`.
     */
    public function isLivewireComponent(string $class, ClassIndex $classes): bool
    {
        return $this->isConcrete($class, $classes) && in_array(self::LIVEWIRE_COMPONENT, $this->ancestors($class, $classes), true);
    }

    /**
     * Whether a class that dispatches itself with a static call fires as an event, as it does
     * through the events' `Dispatchable` trait, rather than running as a job through the bus's;
     * a class outside the project, such as `Registered` of Laravel's authentication, counts as
     * an event, since nothing of a job outside the project is project code.
     */
    public function dispatchesItselfAsEvent(string $class, ClassIndex $classes): bool
    {
        return $classes->find($class) === null || in_array(self::EVENT_DISPATCHABLE, $this->traits($class, $classes), true);
    }

    /**
     * Whether Laravel turns an object of the class into JSON as a resource: a concrete class
     * of the project that extends `JsonResource`, also through a collection of resources or
     * `JsonApiResource`, past which Nexus does not see.
     */
    public function isJsonResource(string $class, ClassIndex $classes): bool
    {
        $ancestors = $this->ancestors($class, $classes);

        return $this->isConcrete($class, $classes)
            && array_intersect($ancestors, [self::JSON_RESOURCE, self::JSON_API_RESOURCE, ...self::RESOURCE_COLLECTIONS]) !== [];
    }

    /**
     * Whether the class is a JSON:API resource, which Laravel resolves into a document of its
     * own shape.
     */
    public function isJsonApiResource(string $class, ClassIndex $classes): bool
    {
        return in_array(self::JSON_API_RESOURCE, $this->ancestors($class, $classes), true);
    }

    /**
     * Whether the class is a concrete collection of JSON resources.
     */
    public function isResourceCollection(string $class, ClassIndex $classes): bool
    {
        return $this->isConcrete($class, $classes) && array_intersect($this->ancestors($class, $classes), self::RESOURCE_COLLECTIONS) !== [];
    }

    /**
     * The resource a collection of resources wraps each item in, as
     * `CollectsResources::collects()` picks it: the class the `#[Collects]` of the collection
     * itself names, else the one its `$collects` names, else, for a collection whose name ends
     * with `Collection`, the class named without it, or with `Resource` in its place.
     *
     * @return string|null the resource of the project; null for another class, and when the
     *                     source does not spell the class out or names no resource of the
     *                     project
     */
    public function collectedResource(string $class, ClassIndex $classes): ?string
    {
        $info = $classes->find($class);

        if ($info === null || ! $this->isResourceCollection($class, $classes)) {
            return null;
        }

        $attribute = $info->attribute(self::COLLECTS);
        $property = $this->property($class, self::COLLECTS_PROPERTY, $classes);
        $collected = match (true) {
            $attribute !== null => Ast::className($attribute->argument(0, 'class')),
            $property !== null && $property->hasDefault => $property->defaultString,
            default => $this->namedAfter($info->name, $classes),
        };

        return $collected !== null && $this->isJsonResource($collected, $classes) ? $classes->find($collected)?->name : null;
    }

    /**
     * Whether the project declares the class and it is not abstract.
     */
    private function isConcrete(string $class, ClassIndex $classes): bool
    {
        $info = $classes->find($class);

        return $info !== null && ! $info->isAbstract;
    }

    /**
     * @return list<string> the ancestors of the class, lowercase, ending with the first outside
     *                      the project
     */
    private function ancestors(string $class, ClassIndex $classes): array
    {
        return array_map(strtolower(...), $classes->ancestors($class));
    }

    /**
     * @return list<string> the traits the class and its parts use, lowercase
     */
    private function traits(string $class, ClassIndex $classes): array
    {
        return array_map(strtolower(...), array_merge(...array_map(static fn(ClassInfo $part): array => $part->traits, $classes->parts($class))));
    }

    /**
     * @param list<string> $interfaces lowercase
     */
    private function implementsAny(string $class, array $interfaces, ClassIndex $classes): bool
    {
        return array_intersect(array_map(strtolower(...), $classes->implemented($class)), $interfaces) !== [];
    }

    /**
     * @return PropertyInfo|null the declaration of the property an object of the class has:
     *                           its own, from one of its traits, or the nearest parent's
     */
    private function property(string $class, string $name, ClassIndex $classes): ?PropertyInfo
    {
        foreach ($classes->lineage($class) as $ancestor) {
            foreach ($classes->composition($ancestor) as $part) {
                $property = $part->property($name);

                if ($property !== null) {
                    return $property;
                }
            }
        }

        return null;
    }

    /**
     * @return string|null the first class of the project named after a collection whose name
     *                     ends with {@see self::COLLECTION}, that end replaced as
     *                     {@see self::COLLECTED_ENDS} says; null when none is
     */
    private function namedAfter(string $collection, ClassIndex $classes): ?string
    {
        if (! str_ends_with($collection, self::COLLECTION)) {
            return null;
        }

        $stem = substr($collection, 0, -strlen(self::COLLECTION));

        return array_find(array_map(static fn(string $end): string => $stem . $end, self::COLLECTED_ENDS), static fn(string $name): bool => $classes->find($name) !== null);
    }
}
