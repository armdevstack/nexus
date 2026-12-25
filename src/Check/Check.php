<?php

declare(strict_types=1);

namespace Nexus\Check;

use Nexus\Analysis\AnalysisResult;
use Nexus\Diagnostics\DiagnosticScope;

/**
 * A rule the project must keep, checked against its graph and its code, such as an accessor
 * that must take the null its column allows.
 */
interface Check
{
    /**
     * The name of the check in kebab case, such as `nullable-column-accessor`: each finding
     * carries it, and its diagnostics come from it.
     */
    public function name(): string;

    /**
     * @param DiagnosticScope $diagnostics where the check notes a construct it cannot read, so
     *                                     that what it did not check is never silent
     *
     * @return list<Finding> each place the project breaks the rule
     */
    public function check(AnalysisResult $analysis, DiagnosticScope $diagnostics): array;
}
