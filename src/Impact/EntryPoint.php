<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Node;

/**
 * An action, a job, a listener or a resource of the graph whose code is in the project:
 * Laravel runs its methods on its own, for a request, from the queue, for an event or as it
 * sends the resource, and a change reaches it through what they run.
 */
final readonly class EntryPoint
{
    /**
     * @param string $class the class Laravel runs the methods of
     * @param non-empty-list<string> $methods the methods Laravel runs on it, the one that
     *                                        handles the request, the job, the event or the
     *                                        resource first
     */
    private function __construct(
        public Node $node,
        public string $class,
        public array $methods,
    ) {}

    /**
     * @return self|null the entry the node is; null for another kind of node, for one whose
     *                   code is outside the project, and for one whose attributes do not name
     *                   its class and method
     */
    public static function of(Node $node): ?self
    {
        $class = $node->attributes['class'] ?? null;
        $method = $node->attributes['method'] ?? null;
        $methods = $node->attributes['methods'] ?? [$method];

        if (! $node->kind->isEntry() || ($node->attributes['in_project'] ?? false) !== true || ! is_string($class) || ! is_string($method) || ! is_array($methods)) {
            return null;
        }

        $named = array_values(array_filter($methods, is_string(...)));

        return new self($node, $class, $named === [] ? [$method] : $named);
    }
}
