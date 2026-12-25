<?php

declare(strict_types=1);

namespace Nexus\Graph;

use Override;
use Stringable;

/**
 * The id of a node: its kind, a colon and what it names, such as `table:posts`. Each kind has
 * its own factory, which writes the format the README documents.
 */
final readonly class NodeId implements Stringable
{
    private function __construct(
        public string $value,
    ) {}

    /**
     * An id as the index stored it, taken as it is.
     */
    public static function fromString(string $value): self
    {
        return new self($value);
    }

    /**
     * A route by its methods, its domain and its URI with one leading slash, as in
     * `route:GET /posts/{post}` or `route:GET admin.blog.test/posts`.
     *
     * @param string $method the HTTP methods of the route joined with `|`, such as `PUT|PATCH`
     * @param string|null $domain the domain the route is bound to, if any
     */
    public static function route(string $method, string $uri, ?string $domain = null): self
    {
        return new self('route:' . $method . ' ' . ($domain ?? '') . '/' . ltrim($uri, '/'));
    }

    /**
     * The controller method a route points to, as in
     * `action:App\Http\Controllers\PostController@show`.
     */
    public static function action(string $class, string $method): self
    {
        return new self("action:{$class}@{$method}");
    }

    /**
     * A class Laravel runs as a job, as in `job:App\Jobs\SendInvoice`.
     */
    public static function job(string $class): self
    {
        return new self("job:{$class}");
    }

    /**
     * The method of a class Laravel runs when an event fires, as in
     * `listener:App\Listeners\SendReceipt@handle`.
     */
    public static function listener(string $class, string $method): self
    {
        return new self("listener:{$class}@{$method}");
    }

    /**
     * A model by its fully qualified class, as in `model:App\Models\Post`.
     */
    public static function model(string $class): self
    {
        return new self("model:{$class}");
    }

    /**
     * An API resource by its fully qualified class, as in
     * `resource:App\Http\Resources\PostResource`.
     */
    public static function resource(string $class): self
    {
        return new self("resource:{$class}");
    }

    /**
     * A table by its name in the database, as in `table:posts`.
     */
    public static function table(string $name): self
    {
        return new self("table:{$name}");
    }

    /**
     * A column within its table, as in `column:posts.user_id`.
     */
    public static function column(string $table, string $column): self
    {
        return new self("column:{$table}.{$column}");
    }

    /**
     * A column name its table no longer has, because a migration dropped or renamed the
     * column, as in `dropped_column:posts.summary`.
     */
    public static function droppedColumn(string $table, string $column): self
    {
        return new self("dropped_column:{$table}.{$column}");
    }

    /**
     * A migration by its file name without `.php`, as in
     * `migration:2024_01_10_000000_create_posts_table`.
     */
    public static function migration(string $name): self
    {
        return new self("migration:{$name}");
    }

    /**
     * Whether both ids name the same node, compared as exact text.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * The id as the index stores it and reports show it.
     */
    #[Override]
    public function __toString(): string
    {
        return $this->value;
    }
}
