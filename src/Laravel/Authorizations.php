<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Graph\SourceLocation;
use Nexus\Php\CallSite;
use Nexus\Php\ClassIndex;
use Nexus\Php\ClassSource;
use Nexus\Php\ReachedMethod;
use Nexus\Project\Project;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Stmt\Return_;

/**
 * Finds where code asks Laravel whether the user may do what the code does: a call of the
 * gate (`Gate::authorize()`, `allows()`, `denies()`, `inspect()` and the like), of a
 * controller's `authorize()` or `authorizeForUser()`, of `can()`, `cannot()`, `cant()` or
 * `canAny()` on a user, and a form request the code takes whose `authorize()` does more than
 * return true. The calls are told by their names, whatever they are made on, so a method of
 * the project named `can()` counts too; authentication, such as `Auth::check()`, is no
 * authorization and does not.
 */
final readonly class Authorizations
{
    /**
     * The gate as code names it: the facade, or its alias.
     */
    private const array GATE = ['illuminate\support\facades\gate', 'gate'];

    /**
     * The methods of the gate that ask whether the user may, lowercase, counted when called
     * on the gate by its facade.
     */
    private const array GATE_METHODS = ['authorize', 'allows', 'denies', 'check', 'any', 'none', 'inspect', 'allowif', 'denyif'];

    /**
     * The methods that ask whether the user may whatever they are called on, lowercase: of a
     * controller, of a user, and of a gate the code was given.
     */
    private const array METHODS = ['authorize', 'authorizeforuser', 'can', 'cannot', 'cant', 'canany', 'allows', 'denies', 'inspect'];

    private const string FORM_REQUEST_METHOD = 'authorize';

    /**
     * @param RequestLifecycle $lifecycle tells the classes that are form requests
     * @param ClassSource $source reads the `authorize()` of a form request
     */
    public function __construct(
        private RequestLifecycle $lifecycle,
        private ClassSource $source,
    ) {}

    /**
     * @param list<ReachedMethod> $reached the methods code runs, those Laravel calls at no hop
     *
     * @return SourceLocation|null the first place the code asks whether the user may: a form
     *                             request a method Laravel calls takes, else the first such
     *                             call in the methods, nearest first; null when it asks
     *                             nowhere Nexus reads
     */
    public function in(Project $project, ClassIndex $classes, array $reached): ?SourceLocation
    {
        foreach ($reached as $method) {
            $found = ($method->hops === 0 ? $this->formRequest($project, $classes, $method) : null) ?? $this->call($method);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * The `authorize()` of a form request the method takes or asks for, which Laravel runs
     * before the method; one that only returns true authorizes nothing.
     */
    private function formRequest(Project $project, ClassIndex $classes, ReachedMethod $method): ?SourceLocation
    {
        foreach (array_merge(...array_values($method->method->variableTypes)) as $type) {
            $owner = $this->lifecycle->isFormRequest($classes, $type) ? $classes->methodOwner($type, self::FORM_REQUEST_METHOD) : null;
            $code = $owner === null ? null : $this->source->method($project, $owner, self::FORM_REQUEST_METHOD);
            $statements = $code?->getStmts() ?? [];
            $first = $statements[0] ?? null;
            $allowsAll = count($statements) === 1 && $first instanceof Return_ && $first->expr instanceof ConstFetch && $first->expr->name->toLowerString() === 'true';

            if ($owner !== null && $code !== null && ! $allowsAll) {
                return $owner->methodLocation(self::FORM_REQUEST_METHOD);
            }
        }

        return null;
    }

    /**
     * The first call in the method that asks whether the user may.
     */
    private function call(ReachedMethod $method): ?SourceLocation
    {
        $call = array_find($method->method->calls, static fn(CallSite $call): bool => $call->isStatic
            ? in_array(strtolower($call->target), self::GATE, true) && in_array(strtolower($call->method), self::GATE_METHODS, true)
            : in_array(strtolower($call->method), self::METHODS, true));

        return $call?->line === null ? null : new SourceLocation($method->method->owner->location->file, $call->line);
    }
}
