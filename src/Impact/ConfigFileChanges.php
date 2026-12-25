<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Graph\Graph;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\ConfigFileReader;
use Nexus\Laravel\ConfigValue;
use Nexus\Laravel\ConfigValues;
use Nexus\Php\ClassIndex;
use Override;

/**
 * Places a change to a config file on the values it changes: a value added, removed or set by
 * other code. A change to code besides the values, such as a variable the values use, or a
 * version Nexus cannot read, changes the whole file.
 */
final readonly class ConfigFileChanges implements FileChanges
{
    /**
     * @param ConfigFileReader $reader reads the values of each version of the file
     */
    public function __construct(
        private ConfigFileReader $reader,
    ) {}

    /**
     * @return ChangeSet|null a change of each value that differs, sorted by key, at its line now
     *                        or, for a removed value or the whole file, at the first changed
     *                        line; none when every value stays the same; null for a file that
     *                        is not a config file
     */
    #[Override]
    public function changes(FileVersions $file, ClassIndex $classes, Graph $graph): ?ChangeSet
    {
        $key = $this->reader->key($file->path);

        if ($key === null) {
            return null;
        }

        $before = $file->before === '' ? new ConfigValues() : $this->reader->read($file->before, $key);
        $after = $this->reader->read($file->after, $key);

        if ($before === null || $after === null || $before->other !== $after->other) {
            return new ChangeSet(config: [new ConfigChange($key, new SourceLocation($file->path, $file->firstChange))]);
        }

        $changes = [];

        foreach ($this->keys($before, $after) as $valueKey) {
            $now = $after->values[$valueKey] ?? null;

            if (($before->values[$valueKey] ?? null)?->code !== $now?->code) {
                $changes[] = new ConfigChange($valueKey, new SourceLocation($file->path, $now->line ?? $file->firstChange));
            }
        }

        usort($changes, static fn(ConfigChange $a, ConfigChange $b): int => strcmp($a->key, $b->key));

        return new ChangeSet(config: $changes);
    }

    /**
     * @return list<string> the key of every value either version sets
     */
    private function keys(ConfigValues $before, ConfigValues $after): array
    {
        $values = [...array_values($before->values), ...array_values($after->values)];

        return array_values(array_unique(array_map(static fn(ConfigValue $value): string => $value->key, $values)));
    }
}
