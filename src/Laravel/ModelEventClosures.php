<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\KeptClosures;
use Override;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;

/**
 * The calls through which a model registers closures for one of its events, as
 * `static::saving(fn (Post $post) => ...)` in its `booted()` or in the boot method of a trait
 * does: Eloquent keeps each closure as a listener of the event of the class being booted,
 * which `static`, `self` and `parent` all pass on, and runs it with the model as the event
 * fires.
 */
final readonly class ModelEventClosures implements KeptClosures
{
    /**
     * The names of the class a call registers closures for the class being booted through.
     */
    private const array BOOTING = ['static', 'self', 'parent'];

    /**
     * The event the call registers its closures for, named as Eloquent fires it, such as
     * `forceDeleted` for `static::forcedeleted(...)`.
     */
    #[Override]
    public function keptAs(StaticCall $call): ?string
    {
        if (! $call->class instanceof Name || ! in_array($call->class->toLowerString(), self::BOOTING, true) || ! $call->name instanceof Identifier) {
            return null;
        }

        $method = $call->name->toString();

        return array_find(ModelEvents::EVENTS, static fn(string $event): bool => strcasecmp($event, $method) === 0);
    }
}
