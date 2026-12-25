<?php

declare(strict_types=1);

namespace Nexus\Laravel;

/**
 * The route groups around a statement of a route file: the attributes that decide which
 * controller method a string action names, merged as RouteGroup::merge() merges them, and the
 * code of each group's attributes, which every route inside changes with.
 */
final readonly class RouteGroup
{
    /**
     * @param string|null $namespace put in front of a string action that starts neither with
     *                               it nor with a backslash
     * @param string|null $controller the controller a method name alone refers to
     * @param list<string> $headers the attributes of each group, printed without comments,
     *                              outermost first
     */
    public function __construct(
        public ?string $namespace = null,
        public ?string $controller = null,
        public array $headers = [],
    ) {}

    /**
     * The group a nested group opens: its namespace joins this one unless it starts with a
     * backslash, as RouteGroup::formatNamespace() joins them, and its controller replaces
     * this one.
     *
     * @param string $header the attributes of the nested group, printed
     */
    public function within(?string $namespace, ?string $controller, string $header): self
    {
        $joined = match (true) {
            $namespace === null => $this->namespace,
            $this->namespace !== null && ! str_starts_with($namespace, '\\') => trim($this->namespace, '\\') . '\\' . trim($namespace, '\\'),
            default => trim($namespace, '\\'),
        };

        return new self($joined, $controller ?? $this->controller, [...$this->headers, $header]);
    }

    /**
     * The code of a statement inside the group, after the attributes of the groups around it.
     */
    public function definition(string $statement): string
    {
        return implode("\n", [...$this->headers, $statement]);
    }
}
