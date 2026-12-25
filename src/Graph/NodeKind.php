<?php

declare(strict_types=1);

namespace Nexus\Graph;

/**
 * What a node of the graph is; the value begins the ids of its nodes, as in `table:posts`. The
 * order of the cases is the order in which affected nodes are listed.
 */
enum NodeKind: string
{
    case Route = 'route';
    case Action = 'action';
    case Job = 'job';
    case Listener = 'listener';
    case Model = 'model';
    case Resource = 'resource';
    case Table = 'table';
    case Column = 'column';
    case DroppedColumn = 'dropped_column';
    case Migration = 'migration';

    /**
     * Whether Laravel runs the code of a node of the kind on its own, as an entry into the
     * project: an action for a request, a job from the queue, a listener for an event, the
     * `toArray()` of a resource as it sends the resource.
     */
    public function isEntry(): bool
    {
        return match ($this) {
            self::Action, self::Job, self::Listener, self::Resource => true,
            default => false,
        };
    }
}
