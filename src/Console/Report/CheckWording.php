<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Check\BaselineEntry;
use Nexus\Check\CheckResult;
use Nexus\Graph\NodeKind;

/**
 * The words of the check reports that people read, text and GitHub annotations: the summary
 * of a run and what a finding of the baseline that is gone asks for, so that both reports
 * say the same thing. The words hold no project text but the counts.
 */
final readonly class CheckWording
{
    /**
     * The last line of a report: how many findings, in how many models and API resources,
     * besides those the baseline accepts; those it accepts that are gone when they fail the
     * run; and how long the analysis and the checks took.
     */
    public function summary(CheckResult $result): string
    {
        $resources = $result->analysis->graph->countNodes(NodeKind::Resource);
        $checked = $this->counted($result->analysis->graph->countNodes(NodeKind::Model), 'model')
            . ($resources === 0 ? '' : ' and ' . $this->counted($resources, 'API resource'))
            . ($result->accepted === 0 ? '' : " besides the {$result->accepted} the baseline accepts");
        $found = $result->findings === [] ? 'No findings' : $this->counted(count($result->findings), 'finding');
        $resolved = array_sum(array_map(static fn(BaselineEntry $entry): int => $entry->count, $result->resolved));
        $stale = $result->failsOnResolved && $resolved > 0
            ? ' The baseline accepts ' . $this->counted($resolved, 'finding') . ' no longer found: generate it again.'
            : '';

        return sprintf('%s in %s.%s Checked in %.2f s.', $found, $checked, $stale, $result->durationSeconds);
    }

    /**
     * What to do about the findings of the baseline the checks no longer find.
     */
    public function resolved(): string
    {
        return 'The baseline still accepts them: generate it again with --generate-baseline to take them out.';
    }

    private function counted(int $count, string $noun): string
    {
        return $count === 1 ? "1 {$noun}" : "{$count} {$noun}s";
    }
}
