<?php

declare(strict_types=1);

namespace Nexus\Graph;

/**
 * What a relation between two nodes means, such as a route that routes to an action or a
 * migration that creates a table; the value is the kind as the index stores it.
 */
enum EdgeKind: string
{
    case RoutesTo = 'routes_to';
    case MapsTo = 'maps_to';
    case Wraps = 'wraps';
    case HasColumn = 'has_column';
    case HadColumn = 'had_column';
    case Creates = 'creates';
    case Alters = 'alters';
    case References = 'references';
    case Uses = 'uses';
    case Writes = 'writes';
}
