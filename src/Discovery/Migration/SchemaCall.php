<?php

declare(strict_types=1);

namespace Nexus\Discovery\Migration;

use Nexus\Php\KnownValues;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;

/**
 * A call to the Schema facade, with what the source says about its variables where it runs.
 */
final readonly class SchemaCall
{
    /**
     * @param StaticCall|MethodCall $call `Schema::create(...)` and the like, the same call
     *                                    on the builder of a connection, or a raw SQL
     *                                    statement such as `DB::statement(...)`
     * @param KnownValues $values what the source says about variables at the statement that
     *                            makes the call
     */
    public function __construct(
        public StaticCall|MethodCall $call,
        public KnownValues $values,
    ) {}
}
