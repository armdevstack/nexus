<?php

declare(strict_types=1);

namespace Nexus\Rules;

use Nexus\Graph\Edge;
use Nexus\Graph\Node;

/**
 * A route that breaks a rule.
 */
final readonly class Violation
{
    /**
     * @param Node $route the route the rule is about
     * @param Node|null $action the action that handles it, when Nexus reads one
     * @param list<string> $missing what the rule requires and the route lacks, in words
     * @param Edge|null $because the edge that makes the rule about the route: from its action
     *                           to the model it writes or uses; null for a rule that asks
     *                           nothing of the code
     */
    public function __construct(
        public Rule $rule,
        public Node $route,
        public ?Node $action,
        public array $missing,
        public ?Edge $because = null,
    ) {}

    /**
     * The violation in a sentence, such as "POST /users writes App\Models\User without the
     * middleware can:*.".
     */
    public function message(): string
    {
        $does = $this->because === null ? 'is' : "{$this->because->kind->value} " . substr($this->because->target->value, strlen('model:'));

        return "{$this->route->label} {$does} without " . implode(' and ', $this->missing) . '.';
    }
}
