<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Api\ApiContract;
use Nexus\Api\TypedValue;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;
use Nexus\Laravel\ResourceValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The contract as JSON for a machine to read: the project, the JSON of each API resource as a
 * tree of values, with why Nexus cannot tell more of it, and every diagnostic. The same
 * project gives the same JSON byte for byte, so two contracts can be compared.
 */
final readonly class ContractJsonReport implements ContractReport
{
    /**
     * Prints the contract as one JSON document.
     */
    #[Override]
    public function render(AnalysisResult $analysis, ApiContract $contract, SymfonyStyle $io): void
    {
        $report = [
            'project' => $analysis->project->root,
            'laravel' => $analysis->project->laravelVersion,
            'resources' => array_map(static fn(TypedValue $json): array => [
                'json' => self::value($json->value),
                'doubts' => array_map(Json::doubt(...), $json->doubts),
            ], $contract->resources),
            'diagnostics' => array_map(Json::diagnostic(...), $analysis->diagnostics),
        ];

        $io->writeln(Json::encode($report), OutputInterface::OUTPUT_RAW);
    }

    /**
     * A value as JSON: a scalar or `unknown` by name; a union as `one_of`; a list as `list`;
     * an object as its `fields` in order, with `others` when it may have fields Nexus cannot
     * name; a resource as its class, whether it is a collection, and what it `wraps`. A
     * value Nexus cannot tell is `unknown`.
     *
     * @return string|array<string, mixed>
     */
    private static function value(FieldValue $value): string|array
    {
        return match (true) {
            $value instanceof ScalarValue => $value->value,
            $value instanceof UnionValue => ['one_of' => array_map(self::value(...), $value->members)],
            $value instanceof ListValue => ['list' => self::value($value->items)],
            $value instanceof ObjectValue => self::object($value),
            $value instanceof ResourceValue => ['resource' => $value->class, 'collection' => $value->collection, 'wraps' => self::value($value->wraps)],
            default => 'unknown',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function object(ObjectValue $object): array
    {
        return ['fields' => array_map(self::field(...), $object->fields), 'others' => $object->doubt !== null];
    }

    /**
     * @return array<string, mixed>
     */
    private static function field(ResourceField $field): array
    {
        return ['name' => $field->name, 'json' => self::value($field->value), 'optional' => $field->optional, 'location' => (string) $field->location];
    }
}
