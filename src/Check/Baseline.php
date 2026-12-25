<?php

declare(strict_types=1);

namespace Nexus\Check;

/**
 * The findings a project accepts for now, so that the checks report only new ones. A finding
 * is known by its check, its file and its subject, never by its line or its message, so it
 * stays accepted when the code around it moves or Nexus words it anew.
 */
final readonly class Baseline
{
    /**
     * @param list<BaselineEntry> $entries sorted by file, check and subject, each once
     */
    private function __construct(
        public array $entries,
    ) {}

    /**
     * The baseline that accepts the findings, each as often as it occurs.
     *
     * @param list<Finding> $findings
     */
    public static function of(array $findings): self
    {
        return self::withEntries(array_map(BaselineEntry::of(...), $findings));
    }

    /**
     * The baseline of the entries, those of the same findings merged into one with their
     * counts added up.
     *
     * @param list<BaselineEntry> $entries
     */
    public static function withEntries(array $entries): self
    {
        $merged = [];

        foreach ($entries as $entry) {
            $key = $entry->key();
            $merged[$key] = isset($merged[$key]) ? $entry->withCount($merged[$key]->count + $entry->count) : $entry;
        }

        ksort($merged, SORT_STRING);

        return new self(array_values($merged));
    }

    /**
     * Splits the findings into those the baseline accepts and the new ones, and tells which
     * of its entries no finding takes up any more, as when the code was fixed.
     *
     * @param list<Finding> $findings sorted, as the checks give them
     */
    public function match(array $findings): BaselineMatch
    {
        $left = [];

        foreach ($this->entries as $entry) {
            $left[$entry->key()] = $entry->count;
        }

        $new = [];
        $accepted = 0;

        foreach ($findings as $finding) {
            $key = BaselineEntry::of($finding)->key();

            if (($left[$key] ?? 0) > 0) {
                $left[$key]--;
                $accepted++;
            } else {
                $new[] = $finding;
            }
        }

        $resolved = array_filter(
            array_map(static fn(BaselineEntry $entry): BaselineEntry => $entry->withCount($left[$entry->key()]), $this->entries),
            static fn(BaselineEntry $entry): bool => $entry->count > 0,
        );

        return new BaselineMatch($new, $accepted, array_values($resolved));
    }
}
