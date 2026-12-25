<?php

declare(strict_types=1);

namespace Nexus\Impact\Diff;

/**
 * How a file changed since the base, as git reports it; a file git does not track yet counts
 * as added, and a moved file as renamed, whether or not its content changed.
 */
enum FileStatus: string
{
    case Added = 'added';
    case Modified = 'modified';
    case Renamed = 'renamed';
    case Deleted = 'deleted';
}
