<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Graph;
use Nexus\Graph\NodeId;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\RegisteredRoutes;
use Nexus\Laravel\RouteFileReader;
use Nexus\Laravel\RouteRegistration;
use Nexus\Php\ClassIndex;
use Override;

/**
 * Places a change to a route file on the controller methods whose routes it changes: a route
 * added, removed, or registered by different code, its group attributes included.
 *
 * It places a change only when it can tell everything the change does. A change to any other
 * statement, such as a closure route or a group that loads another file, a route moved before
 * or after another one, and a route to a method the routes of the project do not list leave
 * the file unplaced, as before.
 */
final readonly class RouteFileChanges implements FileChanges
{
    /**
     * Where Laravel keeps route files.
     */
    private const string DIRECTORY = 'routes/';

    /**
     * @param RouteFileReader $reader reads what each version of the file registers
     */
    public function __construct(
        private RouteFileReader $reader,
    ) {}

    /**
     * @param ClassIndex $classes the project classes, as the router finds controllers
     * @param Graph $graph the routes and actions of the project now
     *
     * @return ChangeSet|null a change of each action whose routes changed, sorted, at its first
     *                        new route or at the first changed line, and none for a file whose
     *                        routes stay the same; null for a file outside the routes
     *                        directory and for a change Nexus cannot place
     */
    #[Override]
    public function changes(FileVersions $file, ClassIndex $classes, Graph $graph): ?ChangeSet
    {
        if (! str_starts_with($file->path, self::DIRECTORY)) {
            return null;
        }

        $before = $this->reader->read($file->before, $classes);
        $after = $this->reader->read($file->after, $classes);

        if ($before === null || $after === null || $this->sorted($before->other) !== $this->sorted($after->other) || $this->reordered($before, $after)) {
            return null;
        }

        $changes = [];

        foreach ($this->changedActions($before, $after) as $value => $line) {
            $node = NodeId::fromString($value);

            if (! $graph->hasNode($node)) {
                return null;
            }

            $changes[] = new NodeChange($node, new SourceLocation($file->path, $line ?? $file->firstChange));
        }

        return new ChangeSet(nodes: $changes);
    }

    /**
     * @return array<string, int|null> the node of each action whose routes changed => the line
     *                                 of its first route the earlier version did not have;
     *                                 null for an action that only lost routes
     */
    private function changedActions(RegisteredRoutes $before, RegisteredRoutes $after): array
    {
        $earlier = $this->definitions($before);
        $now = $this->definitions($after);
        $changed = [];

        foreach ([...$after->registrations, ...$before->registrations] as $route) {
            $node = $this->node($route);

            if (($earlier[$node] ?? []) !== ($now[$node] ?? [])) {
                $changed[$node] ??= $this->newLine($route, $earlier[$node] ?? [], $after);
            }
        }

        ksort($changed, SORT_STRING);

        return $changed;
    }

    /**
     * @param list<string> $earlier the definitions the action had before
     *
     * @return int|null the line of the first route of the action that the earlier version did
     *                  not register
     */
    private function newLine(RouteRegistration $route, array $earlier, RegisteredRoutes $after): ?int
    {
        $node = $this->node($route);
        $new = array_find(
            $after->registrations,
            fn(RouteRegistration $now): bool => $this->node($now) === $node && ! in_array($now->definition, $earlier, true),
        );

        return $new?->line;
    }

    /**
     * Whether the statements both versions have come in another order. A statement only one
     * version has is a change of its own; it does not move the others.
     */
    private function reordered(RegisteredRoutes $before, RegisteredRoutes $after): bool
    {
        return $this->kept($before->statements, $after->statements) !== $this->kept($after->statements, $before->statements);
    }

    /**
     * @param list<string> $statements
     * @param list<string> $other the statements of the other version
     *
     * @return list<string> the statements the other version has too, in their order
     */
    private function kept(array $statements, array $other): array
    {
        return array_values(array_filter($statements, static fn(string $statement): bool => in_array($statement, $other, true)));
    }

    /**
     * @return array<string, list<string>> the node of each action => the definitions of its
     *                                     routes, sorted
     */
    private function definitions(RegisteredRoutes $routes): array
    {
        $definitions = [];

        foreach ($routes->registrations as $route) {
            $definitions[$this->node($route)][] = $route->definition;
        }

        return array_map($this->sorted(...), $definitions);
    }

    private function node(RouteRegistration $route): string
    {
        return NodeId::action($route->action->class, $route->action->method)->value;
    }

    /**
     * @param list<string> $strings
     *
     * @return list<string>
     */
    private function sorted(array $strings): array
    {
        sort($strings, SORT_STRING);

        return $strings;
    }
}
