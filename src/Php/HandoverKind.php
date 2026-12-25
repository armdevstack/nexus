<?php

declare(strict_types=1);

namespace Nexus\Php;

/**
 * How code hands the framework an object, or creates one the framework may run methods of
 * later, which tells what the framework runs for it.
 */
enum HandoverKind: string
{
    /**
     * Run as a job: the method of the object that handles it.
     */
    case Job = 'job';

    /**
     * Fired as an event: the listeners of the event, and what broadcasts it.
     */
    case Event = 'event';

    /**
     * Sent as a mail: the methods that build it.
     */
    case Mail = 'mail';

    /**
     * Sent as a notification: the methods that route it through each of its channels.
     */
    case Notification = 'notification';

    /**
     * Dispatched by a static call of its own class, which runs it as a job or fires it as an
     * event, as the class dispatches.
     */
    case SelfDispatched = 'self-dispatched';

    /**
     * Created with `new` or the static `make()` of its class, which the framework may turn
     * into JSON when it sends the object: the methods that resolve a JSON resource, and each
     * resource a collection of them wraps its items in.
     */
    case Created = 'created';

    /**
     * Wrapped around each item of the collection the static `collection()` of its class
     * creates: the methods that resolve each item, when the object is a JSON resource.
     */
    case Collected = 'collected';

    /**
     * Turned by its own `toResource()`, given no resource, into the JSON resource the
     * framework picks for its class: what that resource runs as it is created and sent.
     */
    case ToResource = 'to-resource';

    /**
     * Turned, with the other objects of its collection, by the collection's
     * `toResourceCollection()`, given no resource, into the collection of JSON resources the
     * framework picks for its class: what that collection runs as it is created and sent.
     */
    case ToResourceCollection = 'to-resource-collection';
}
