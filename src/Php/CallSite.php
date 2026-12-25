<?php

declare(strict_types=1);

namespace Nexus\Php;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

/**
 * A method call in the source, reduced to what decides which method it runs.
 */
final readonly class CallSite
{
    /**
     * @param string $target what the call is made on: `$this` or another variable as `$name`,
     *                       `self`, `static`, `parent`, a fully qualified class for a static
     *                       call, an object created with `new` or a constant of the class,
     *                       what an object is asked of the service container by: a class or
     *                       a name bound to one, or, for a call on what another call returns,
     *                       that call's key in parentheses
     * @param list<string> $properties the properties read from the target before the call, in order
     * @param bool $isStatic whether the call is written `Target::method()`
     * @param string|null $constant the constant of the target class the call is made on, such
     *                              as the enum case `Draft` in `Status::Draft->label()`
     * @param bool $isExact whether the target is the very class of the object: one the code
     *                      creates with `new`, or a model a query finds, which the service
     *                      container never builds
     * @param CallSite|null $returnedBy the call whose returned object the call is made on, such
     *                                  as `find()` in `$this->posts->find($id)->publish()`;
     *                                  the target is then that call's key in parentheses
     * @param bool $isQuery whether the call is made on a query of the objects of the target
     *                      class, such as `Post::where(...)->firstOrCreate()` or
     *                      `$post->comments()->create()`, which runs no method of the class
     * @param int|null $line the line the call starts on, the first of them when a method makes
     *                       the same call more than once
     */
    public function __construct(
        public string $method,
        public string $target,
        public array $properties = [],
        public bool $isStatic = false,
        public ?string $constant = null,
        public bool $isExact = false,
        public ?CallSite $returnedBy = null,
        public bool $isQuery = false,
        public ?int $line = null,
    ) {}

    /**
     * @param ContainerRequests $container tells a target the service container builds, as in
     *                                     `app(Billing::class)->charge()`
     * @param ScopeFetches|null $fetches tells the very class of the object an expression
     *                                  fetches through the framework, such as the model
     *                                  `Post::findOrFail($id)` finds, and the class of the
     *                                  objects of a query, for a call made on it at once
     *
     * @return self|null null for a call whose method or target is computed at runtime, or is
     *                   made on what such a call returns
     */
    public static function fromCall(MethodCall|NullsafeMethodCall|StaticCall $call, ContainerRequests $container, ?ScopeFetches $fetches = null): ?self
    {
        $site = self::read($call, $container, $fetches);

        return $site === null ? null : new self($site->method, $site->target, $site->properties, $site->isStatic, $site->constant, $site->isExact, $site->returnedBy, $site->isQuery, $call->getStartLine());
    }

    /**
     * The call as {@see fromCall()} gives it, without its line.
     */
    private static function read(MethodCall|NullsafeMethodCall|StaticCall $call, ContainerRequests $container, ?ScopeFetches $fetches): ?self
    {
        if (! $call->name instanceof Identifier) {
            return null;
        }

        if ($call instanceof StaticCall) {
            return $call->class instanceof Name ? new self($call->name->toString(), $call->class->toString(), isStatic: true) : null;
        }

        $properties = [];
        $receiver = $call->var;

        while (($receiver instanceof PropertyFetch || $receiver instanceof NullsafePropertyFetch) && $receiver->name instanceof Identifier) {
            array_unshift($properties, $receiver->name->toString());
            $receiver = $receiver->var;
        }

        if ($receiver instanceof ClassConstFetch && $receiver->class instanceof Name && $receiver->name instanceof Identifier) {
            return new self($call->name->toString(), $receiver->class->toString(), $properties, constant: $receiver->name->toString());
        }

        $isCreated = $receiver instanceof New_ && $receiver->class instanceof Name;
        $target = match (true) {
            $receiver instanceof Variable && is_string($receiver->name) => "\${$receiver->name}",
            $receiver instanceof New_ && $receiver->class instanceof Name => $receiver->class->toString(),
            default => $container->requested($receiver),
        };
        $found = $target === null ? $fetches?->fetched($receiver) : null;
        $queried = $target === null && $found === null && $properties === [] ? $fetches?->queried($receiver) : null;

        if ($found !== null || $queried !== null) {
            return new self($call->name->toString(), $found ?? $queried, $properties, isExact: $found !== null, isQuery: $queried !== null);
        }

        if ($target === null) {
            return self::onReturned($call->name->toString(), $receiver, $properties, $container, $fetches);
        }

        return new self($call->name->toString(), $target, $properties, isExact: $isCreated);
    }

    /**
     * Whether the call stays on the object, or the class, the calling method runs for: it is
     * made through `$this`, `self`, `static` or `parent`, with no property read on the way.
     */
    public function isOnSameObject(): bool
    {
        return $this->properties === [] && $this->constant === null && in_array(strtolower($this->target), ['$this', 'self', 'static', 'parent'], true);
    }

    /**
     * Identifies the call by its target, the properties read on the way and the method, such
     * as `$this->orders::create` for `$this->orders->create()`, so a method keeps each distinct
     * call once; an object of the very class named is told from one the container builds, and
     * a query of the objects of a class from both.
     */
    public function key(): string
    {
        $target = match (true) {
            $this->constant !== null => "{$this->target}::{$this->constant}",
            $this->isExact => "exactly {$this->target}",
            $this->isQuery => "query of {$this->target}",
            default => $this->target,
        };

        return implode('->', [$target, ...$this->properties]) . "::{$this->method}";
    }

    /**
     * A call made on the object another call returns, such as `publish()` in
     * `$this->posts->find($id)->publish()`.
     *
     * @param list<string> $properties the properties read from the returned object before the
     *                                 call, in order
     * @param ScopeFetches|null $fetches tells what an expression fetches through the framework
     *
     * @return self|null null when the receiver is no call Nexus reads
     */
    private static function onReturned(string $method, Expr $receiver, array $properties, ContainerRequests $container, ?ScopeFetches $fetches): ?self
    {
        $returnedBy = $receiver instanceof MethodCall || $receiver instanceof NullsafeMethodCall || $receiver instanceof StaticCall ? self::fromCall($receiver, $container, $fetches) : null;

        return $returnedBy === null ? null : new self($method, "({$returnedBy->key()})", $properties, returnedBy: $returnedBy);
    }
}
