<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Console\TerminalText;
use Nexus\Rules\RulesResult;
use Nexus\Rules\Violation;
use Override;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The routes that break a rule, for people: a table for each rule that is broken, with where
 * the action of each route is and why the rule is about it.
 */
final readonly class RulesTextReport implements RulesReport
{
    /**
     * @param string $version the version of Nexus the title shows
     * @param RulesWording $wording the words the reports share
     */
    public function __construct(
        private string $version,
        private RulesWording $wording,
    ) {}

    /**
     * Prints the warnings of the analysis, the broken rules, what kept a rule from holding
     * every route, and the summary.
     */
    #[Override]
    public function render(AnalysisResult $analysis, RulesResult $result, SymfonyStyle $io): void
    {
        $io->title("Nexus for Laravel {$this->version}");

        foreach (AnalysisWarnings::lines($analysis->diagnostics) as $warning) {
            $io->warning($warning);
        }

        $byRule = [];

        foreach ($result->violations as $violation) {
            $byRule[$violation->rule->name][] = $violation;
        }

        foreach ($byRule as $rule => $violations) {
            $io->section(TerminalText::escape($rule));
            $io->table(['Route', 'Without', 'Action', 'Because it'], array_map($this->row(...), $violations));
        }

        foreach ($result->notes as $note) {
            $io->note(TerminalText::visible($note));
        }

        $result->violations === [] ? $io->success($this->wording->summary($result)) : $io->error($this->wording->summary($result));
    }

    /**
     * @return list<string>
     */
    private function row(Violation $violation): array
    {
        return [
            TerminalText::escape($violation->route->label),
            TerminalText::escape(implode(' and ', $violation->missing)),
            TerminalText::escape((string) $violation->action?->location),
            TerminalText::escape($this->wording->because($violation)),
        ];
    }
}
