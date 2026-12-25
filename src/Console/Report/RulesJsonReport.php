<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Rules\Rule;
use Nexus\Rules\RulesResult;
use Nexus\Rules\Violation;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The routes that break a rule as JSON: the rules checked, each violation with its route, its
 * action and the edge that makes the rule about it, and what kept a rule from holding every
 * route.
 */
final readonly class RulesJsonReport implements RulesReport
{
    /**
     * Prints one JSON document.
     */
    #[Override]
    public function render(AnalysisResult $analysis, RulesResult $result, SymfonyStyle $io): void
    {
        $io->writeln(Json::encode([
            'project' => $analysis->project->root,
            'summary' => ['routes' => $result->routes, 'rules' => count($result->rules), 'violations' => count($result->violations)],
            'rules' => array_map(static fn(Rule $rule): string => $rule->name, $result->rules),
            'violations' => array_map($this->violation(...), $result->violations),
            'notes' => $result->notes,
            'warnings' => AnalysisWarnings::lines($analysis->diagnostics),
        ]), OutputInterface::OUTPUT_RAW);
    }

    /**
     * @return array<string, mixed>
     */
    private function violation(Violation $violation): array
    {
        return [
            'rule' => $violation->rule->name,
            'route' => $violation->route->id->value,
            'action' => $violation->action?->id->value,
            'location' => $violation->action?->location === null ? null : (string) $violation->action->location,
            'missing' => $violation->missing,
            'because' => $violation->because === null ? null : Json::edge($violation->because),
            'message' => $violation->message(),
        ];
    }
}
