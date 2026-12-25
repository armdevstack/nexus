<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Node;

/**
 * The models of a graph by the enums and cast classes their casts name, read once for an
 * impact run. Eloquent runs a cast whenever it reads or writes the attribute, so a change in
 * one reaches the model; a model whose casts Nexus cannot all read may cast to any of them.
 */
final readonly class CastedModels
{
    /**
     * @param array<string, list<Node>> $byClass each project class or enum a cast names, as the
     *                                           class index spells it => the models whose casts
     *                                           name it
     * @param list<Node> $unread the models whose casts Nexus cannot all read
     * @param list<string> $castable the project enums and classes a cast can name, which a model
     *                               of `$unread` may cast to; empty when no model is unread
     */
    public function __construct(
        public array $byClass = [],
        public array $unread = [],
        public array $castable = [],
    ) {}
}
