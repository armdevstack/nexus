<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Api\ContractChange;
use Nexus\Api\ContractChangeKind;
use Nexus\Api\ContractComparison;

/**
 * The words of the reports of `contract:changes` that people read, text and GitHub
 * annotations, so that both say the same thing: what a change did, as a few words and as a
 * sentence, and the summary of a comparison. The words hold the names of resources and
 * fields and the base revision as they are; each report shows them safely.
 */
final readonly class ContractChangeWording
{
    /**
     * What the change did, in a few words, as a column of a table shows it.
     */
    public function change(ContractChangeKind $kind): string
    {
        return match ($kind) {
            ContractChangeKind::ResourceRemoved => 'resource removed',
            ContractChangeKind::FieldRemoved => 'removed',
            ContractChangeKind::FieldOptional => 'may be missing',
            ContractChangeKind::TypeChanged => 'JSON changed',
            ContractChangeKind::Untold => 'JSON Nexus cannot tell',
            ContractChangeKind::TypeNarrowed => 'JSON changed, still fits',
            ContractChangeKind::FieldAdded => 'added',
            ContractChangeKind::OptionalFieldRemoved => 'removed, was optional',
            ContractChangeKind::ResourceAdded => 'resource added',
        };
    }

    /**
     * Whether the change breaks a client of the contract at the base: `yes`, `no`, or
     * `maybe` where Nexus cannot tell.
     */
    public function breaks(ContractChangeKind $kind): string
    {
        return match (true) {
            $kind->breaks() => 'yes',
            $kind === ContractChangeKind::Untold => 'maybe',
            default => 'no',
        };
    }

    /**
     * What the change did, as a sentence that names the resource, the field, the JSON before
     * and after, and the base, and says whether a client breaks; for a field that is gone,
     * also where the base gave it.
     */
    public function sentence(ContractChange $change, string $base): string
    {
        $field = "{$change->path} of {$change->resource}";
        $given = "given at {$base}" . ($change->location === null ? '' : " in {$change->location}");

        return match ($change->kind) {
            ContractChangeKind::ResourceRemoved => "{$change->resource} is gone since {$base}: a client of it breaks.",
            ContractChangeKind::FieldRemoved => "{$field}, {$given}, is gone: a client that reads it breaks.",
            ContractChangeKind::FieldOptional => "{$field} may be missing, where at {$base} it was always there: a client that reads it breaks.",
            ContractChangeKind::TypeChanged => "{$field} gives {$change->after}, where at {$base} it gave {$change->before}: a client of that JSON breaks.",
            ContractChangeKind::Untold => "{$field} gives {$change->after}, where at {$base} it gave {$change->before}, and Nexus cannot tell whether a client takes it.",
            ContractChangeKind::TypeNarrowed => "{$field} gives {$change->after}, where at {$base} it gave {$change->before}: a client of that JSON takes it.",
            ContractChangeKind::FieldAdded => "{$field} is new since {$base}: {$change->after}.",
            ContractChangeKind::OptionalFieldRemoved => "{$field}, which the JSON could lack, {$given}, is gone: a client reads it only where it is there.",
            ContractChangeKind::ResourceAdded => "{$change->resource} is new since {$base}.",
        };
    }

    /**
     * The last line of a report: how many changes, to how many resources, since the base, and
     * how many of them break a client or may.
     */
    public function summary(ContractComparison $comparison): string
    {
        if ($comparison->changes === []) {
            return "The JSON of the API resources is the same as at {$comparison->base}.";
        }

        $resources = count(array_unique(array_map(static fn(ContractChange $change): string => $change->resource, $comparison->changes)));
        $breaking = count($comparison->breaking());
        $untold = count(array_filter($comparison->changes, static fn(ContractChange $change): bool => $change->kind === ContractChangeKind::Untold));

        return sprintf(
            '%s to the JSON of %s since %s; %s a client of the contract there.%s',
            $this->counted(count($comparison->changes), 'change'),
            $this->counted($resources, 'API resource'),
            $comparison->base,
            match ($breaking) {
                0 => 'none breaks',
                1 => '1 breaks',
                default => "{$breaking} break",
            },
            match ($untold) {
                0 => '',
                1 => ' Nexus cannot tell whether 1 of them does.',
                default => " Nexus cannot tell whether {$untold} of them do.",
            },
        );
    }

    private function counted(int $count, string $noun): string
    {
        return $count === 1 ? "1 {$noun}" : "{$count} {$noun}s";
    }
}
