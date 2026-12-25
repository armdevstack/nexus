<?php

declare(strict_types=1);

namespace Nexus\Check;

use Nexus\Project\PathPatterns;

/**
 * How a project wants `check` to run, as the `check` object of its settings file gives it:
 * the checks it turns off, the paths whose findings it leaves out, where its baseline is, and
 * whether a stale baseline fails the run.
 */
final readonly class CheckSettings
{
    /**
     * @param list<string> $skippedChecks the names of the checks not to run
     * @param PathPatterns $skippedPaths the paths whose findings are not reported
     * @param string|null $baseline the baseline file relative to the root, with `/`; null for
     *                              the default one
     * @param bool $failOnResolved whether a finding the baseline accepts that is gone fails
     *                             the run, so that the baseline only ever shrinks
     */
    public function __construct(
        public array $skippedChecks = [],
        public PathPatterns $skippedPaths = new PathPatterns(),
        public ?string $baseline = null,
        public bool $failOnResolved = false,
    ) {}
}
