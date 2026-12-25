<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Api\ApiContract;
use Nexus\Api\TypedValue;
use Nexus\Console\TerminalText;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;
use Override;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The contract for a person to read: the warnings of the analysis, then each API resource with
 * the JSON of each field, a field the JSON may lack marked with `?`, and why Nexus cannot tell
 * more of it. Text from the project is printed on one line.
 */
final readonly class ContractTextReport implements ContractReport
{
    /**
     * @param string $version the version of Nexus the title shows
     */
    public function __construct(
        private string $version,
    ) {}

    /**
     * Prints the report, ending with how many resources, fields and doubts it holds.
     */
    #[Override]
    public function render(AnalysisResult $analysis, ApiContract $contract, SymfonyStyle $io): void
    {
        $io->title("Nexus for Laravel {$this->version}");
        $io->definitionList(
            ['Project' => TerminalText::escape($analysis->project->root)],
            ['Laravel' => TerminalText::escape($analysis->project->laravelVersion ?? 'unknown')],
        );

        foreach (AnalysisWarnings::lines($analysis->diagnostics) as $warning) {
            $io->warning($warning);
        }

        foreach ($contract->resources as $class => $json) {
            $this->renderResource($class, $json, $io);
        }

        $io->success(self::summary($contract));
    }

    private function renderResource(string $class, TypedValue $json, SymfonyStyle $io): void
    {
        $io->section(TerminalText::line($class));
        $fields = self::fields($json);

        if ($fields !== []) {
            $io->table(['Field', 'JSON'], array_map(static fn(ResourceField $field): array => [
                TerminalText::line($field->name . ($field->optional ? '?' : '')),
                TerminalText::line($field->value->key()),
            ], $fields));
        }

        if ($json->doubts !== []) {
            $io->listing(array_map(self::doubt(...), $json->doubts));
        }
    }

    /**
     * @return list<ResourceField>
     */
    private static function fields(TypedValue $json): array
    {
        return $json->value instanceof ObjectValue ? $json->value->fields : [];
    }

    /**
     * A doubt on one line: where Nexus could not tell, then why.
     */
    private static function doubt(Doubt $doubt): string
    {
        return TerminalText::line(($doubt->location === null ? '' : "{$doubt->location} ") . $doubt->reason);
    }

    /**
     * The last line: how many resources, fields and doubts.
     */
    private static function summary(ApiContract $contract): string
    {
        $fields = array_sum(array_map(static fn(TypedValue $json): int => count(self::fields($json)), $contract->resources));
        $doubts = array_sum(array_map(static fn(TypedValue $json): int => count($json->doubts), $contract->resources));

        return sprintf(
            'The JSON of %s and %s; %s.',
            self::counted(count($contract->resources), 'API resource'),
            self::counted($fields, 'field'),
            $doubts === 0 ? 'Nexus can tell all of it' : self::counted($doubts, 'doubt') . ' of what Nexus cannot tell, listed under each resource',
        );
    }

    private static function counted(int $count, string $noun): string
    {
        return $count === 1 ? "1 {$noun}" : "{$count} {$noun}s";
    }
}
