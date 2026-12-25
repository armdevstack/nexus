<?php

declare(strict_types=1);

namespace Nexus\Discovery\Route;

use Nexus\Graph\NodeId;

/**
 * One route as `artisan route:list --json` prints it: its HTTP methods, URI, name, domain,
 * action and middleware.
 */
final readonly class RouteEntry
{
    private const string CLOSURE = 'Closure';

    /**
     * @param list<string> $methods the HTTP methods, without the HEAD Laravel adds to GET
     * @param string|null $domain the domain the route is bound to, if any
     * @param string $action `Controller@method`, the class alone for an invokable controller,
     *                       or `Closure`
     * @param list<string> $middleware
     */
    public function __construct(
        public array $methods,
        public string $uri,
        public ?string $name,
        public ?string $domain,
        public string $action,
        public array $middleware,
    ) {}

    /**
     * @param array<mixed> $data one entry of `artisan route:list --json`
     */
    public static function fromArray(array $data): ?self
    {
        $method = $data['method'] ?? null;
        $uri = $data['uri'] ?? null;
        $action = $data['action'] ?? null;

        if (! is_string($method) || ! is_string($uri) || ! is_string($action)) {
            return null;
        }

        $name = $data['name'] ?? null;
        $domain = $data['domain'] ?? null;
        $middleware = $data['middleware'] ?? null;

        return new self(
            methods: self::methods($method),
            uri: $uri,
            name: is_string($name) ? $name : null,
            domain: is_string($domain) && $domain !== '' ? $domain : null,
            action: ltrim($action, '\\'),
            middleware: is_array($middleware) ? array_values(array_filter($middleware, is_string(...))) : [],
        );
    }

    /**
     * Identifies the route in the graph by its methods, domain and URI, as in
     * `route:GET /posts/{post}`.
     */
    public function id(): NodeId
    {
        return NodeId::route(implode('|', $this->methods), $this->uri, $this->domain);
    }

    /**
     * The label of the route's node: its methods, then its domain and URI, such as
     * `GET|POST /posts` or `GET admin.blog.test/posts`.
     */
    public function label(): string
    {
        return implode('|', $this->methods) . ' ' . ($this->domain ?? '') . '/' . ltrim($this->uri, '/');
    }

    /**
     * The controller class that handles the route, or null for a closure route.
     */
    public function controllerClass(): ?string
    {
        if ($this->action === self::CLOSURE) {
            return null;
        }

        return explode('@', $this->action, 2)[0];
    }

    /**
     * The controller method that handles the route; `__invoke` when the action names only the
     * class, as for an invokable controller.
     */
    public function controllerMethod(): string
    {
        return explode('@', $this->action, 2)[1] ?? '__invoke';
    }

    /**
     * @return list<string>
     */
    private static function methods(string $method): array
    {
        $methods = explode('|', $method);

        if (in_array('GET', $methods, true)) {
            $methods = array_values(array_diff($methods, ['HEAD']));
        }

        return $methods;
    }
}
