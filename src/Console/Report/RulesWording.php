<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Rules\RulesResult;
use Nexus\Rules\Violation;

/**
 * The words the reports of the rules share, so the same result reads the same in every
 * medium.
 */
final readonly class RulesWording
{
    /**
     * The last line of a report, which holds counts and no text of the project: how many
     * routes break how many rules, or that every route keeps them.
     */
    public function summary(RulesResult $result): string
    {
        $rules = count($result->rules);
        $counted = static fn(int $count, string $noun): string => $count === 1 ? "1 {$noun}" : "{$count} {$noun}s";

        if ($result->violations === []) {
            return "The {$counted($result->routes, 'route')} of the project " . ($result->routes === 1 ? 'keeps' : 'keep') . " its {$counted($rules, 'rule')}.";
        }

        $broken = count(array_unique(array_map(static fn(Violation $violation): string => $violation->rule->name, $result->violations)));

        return "{$counted(count($result->violations), 'route')} of {$result->routes} " . (count($result->violations) === 1 ? 'breaks' : 'break') . " {$counted($broken, 'rule')} of {$rules}.";
    }

    /**
     * Why the rule is about the route, such as "writes App\Models\User at
     * app/Http/Controllers/UserController.php:12, inferred through the code it calls"; nothing
     * for a rule that asks nothing of the code.
     */
    public function because(Violation $violation): string
    {
        $edge = $violation->because;

        if ($edge === null) {
            return '';
        }

        $where = $edge->evidence === null ? '' : " at {$edge->evidence}";

        return "{$edge->kind->value} " . substr($edge->target->value, strlen('model:')) . $where . ($edge->confidence->value === 'certain' ? '' : ", {$edge->confidence->value} through the code it calls");
    }
}
