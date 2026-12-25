<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;

/**
 * The directories Laravel discovers the listeners of the project in, the places that name one
 * Nexus cannot read, and those that set how Laravel guesses the class a file declares.
 */
final readonly class EventDiscovery
{
    /**
     * @param list<string> $directories relative to the project root, each a pattern `glob()`
     *                                  may expand, as Laravel reads them
     * @param list<SourceLocation> $unread the places that name a directory, or tell whether to
     *                                     discover, in a way Nexus cannot read
     * @param list<SourceLocation> $guessers the places that give `DiscoverEvents` a callback
     *                                       to guess the class of each file with, which Nexus
     *                                       does not run
     */
    public function __construct(
        public array $directories = [],
        public array $unread = [],
        public array $guessers = [],
    ) {}
}
