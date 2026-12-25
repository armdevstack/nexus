<?php

declare(strict_types=1);

namespace Nexus\Check;

use Nexus\Project\JsonFile;
use Nexus\Project\PathPatterns;
use Nexus\Project\Project;
use Nexus\Project\UnreadableJson;

/**
 * Reads the settings a project commits in `nexus.json` at its root: `{"check":
 * {"skip-checks": [...], "skip-paths": [...], "baseline": "...", "fail-on-resolved": true}}`,
 * every part optional. A setting Nexus does not know, a check that does not exist or a path that leaves
 * the project stops the run with the reason, since settings read wrong would hide findings.
 */
final readonly class SettingsFile
{
    /**
     * The file, at the root of the project.
     */
    public const string NAME = 'nexus.json';

    /**
     * Far more than any settings take.
     */
    public const int MEBIBYTES = 1;

    /**
     * The nesting of the format as json_decode() counts it, at its deepest: the object, its
     * list of rules, a rule, the routes of the rule, a list in them, and the text in the list.
     */
    public const int DEPTH = 6;

    /**
     * The settings of the file: those of `check`, an object, and the `rules`, which
     * {@see \Nexus\Rules\RulesFile} reads.
     */
    private const array SETTINGS = ['check', 'rules'];

    /**
     * The settings of the `check` object.
     */
    private const array CHECK_SETTINGS = ['skip-checks', 'skip-paths', 'baseline', 'fail-on-resolved'];

    /**
     * Built on the reader that keeps a hostile file from blocking or filling the memory.
     */
    public function __construct(
        private JsonFile $json,
    ) {}

    /**
     * The settings of `check` in the project; the defaults when it has no settings file.
     *
     * @param list<string> $checks the names of the checks there are
     *
     * @throws InvalidSettings
     */
    public function read(Project $project, array $checks): CheckSettings
    {
        $file = $project->path(self::NAME);

        if (! file_exists($file) && ! is_link($file)) {
            return new CheckSettings();
        }

        if (file_exists($file) && ! $project->contains($file)) {
            throw InvalidSettings::linkedOutside($file);
        }

        try {
            $data = $this->json->read($file, self::MEBIBYTES, self::DEPTH);
        } catch (UnreadableJson $exception) {
            throw InvalidSettings::unreadable($file, $exception);
        }

        $check = $this->object($file, $this->object($file, $data, null, self::SETTINGS)['check'] ?? [], 'check', self::CHECK_SETTINGS);

        return new CheckSettings(
            $this->skippedChecks($file, $check, $checks),
            $this->skippedPaths($file, $check),
            $this->baseline($file, $project, $check),
            $this->failOnResolved($file, $check),
        );
    }

    /**
     * @param string|null $name the object as the reasons name it; null for the whole file
     * @param list<string> $settings the settings the object may hold
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidSettings
     */
    private function object(string $file, mixed $data, ?string $name, array $settings): array
    {
        // An empty object decodes to an empty array, the same as an empty list.
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw InvalidSettings::because($file, $name === null ? 'it holds no JSON object' : "{$name} is not an object");
        }

        $in = $name === null ? '' : " in {$name}";

        foreach (array_keys($data) as $key) {
            if (! in_array((string) $key, $settings, true)) {
                throw InvalidSettings::because($file, "there is no setting \"{$key}\"{$in}; the settings{$in} are " . implode(', ', $settings));
            }
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $check
     * @param list<string> $checks
     *
     * @return list<string>
     *
     * @throws InvalidSettings
     */
    private function skippedChecks(string $file, array $check, array $checks): array
    {
        $names = $this->texts($file, $check, 'skip-checks');

        foreach ($names as $name) {
            if (! in_array($name, $checks, true)) {
                throw InvalidSettings::because($file, "check.skip-checks names no check \"{$name}\"; the checks are " . implode(', ', $checks));
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param array<array-key, mixed> $check
     *
     * @throws InvalidSettings
     */
    private function skippedPaths(string $file, array $check): PathPatterns
    {
        return new PathPatterns(array_map(
            fn(string $path): string => $this->path($file, 'check.skip-paths', $path),
            $this->texts($file, $check, 'skip-paths'),
        ));
    }

    /**
     * @param array<array-key, mixed> $check
     *
     * @throws InvalidSettings
     */
    private function baseline(string $file, Project $project, array $check): ?string
    {
        if (! array_key_exists('baseline', $check)) {
            return null;
        }

        if (! is_string($check['baseline'])) {
            throw InvalidSettings::because($file, 'check.baseline is not text');
        }

        $baseline = $this->path($file, 'check.baseline', $check['baseline']);
        $directory = dirname($project->path($baseline));

        // A directory on the way may be a symbolic link, which a checked-out project could point
        // anywhere on the disk: writing the baseline there would replace a file of the user's.
        if (file_exists($directory) && ! $project->contains($directory)) {
            throw InvalidSettings::because($file, "check.baseline \"{$check['baseline']}\" leads outside the project");
        }

        return $baseline;
    }

    /**
     * @param array<array-key, mixed> $check
     *
     * @throws InvalidSettings
     */
    private function failOnResolved(string $file, array $check): bool
    {
        $value = $check['fail-on-resolved'] ?? false;

        if (! is_bool($value)) {
            throw InvalidSettings::because($file, 'check.fail-on-resolved is not true or false');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $check
     *
     * @return list<string> the list of text the setting holds; none when it is not set
     *
     * @throws InvalidSettings
     */
    private function texts(string $file, array $check, string $setting): array
    {
        $values = $check[$setting] ?? [];
        $texts = is_array($values) && array_is_list($values) ? array_values(array_filter($values, is_string(...))) : null;

        if ($texts === null || count($texts) !== count($values)) {
            throw InvalidSettings::because($file, "check.{$setting} is not a list of text");
        }

        return $texts;
    }

    /**
     * A path of the project as findings name it: relative to the root, with `/`, without `.`
     * or empty names.
     *
     * @throws InvalidSettings when it is absolute, leads out of the project or names nothing
     */
    private function path(string $file, string $setting, string $value): string
    {
        if (str_starts_with($value, '/') || preg_match('/^[A-Za-z]:/', $value) === 1) {
            throw InvalidSettings::because($file, "{$setting} \"{$value}\" is not relative to the project");
        }

        $names = array_values(array_filter(explode('/', $value), static fn(string $name): bool => $name !== '' && $name !== '.'));

        if (in_array('..', $names, true)) {
            throw InvalidSettings::because($file, "{$setting} \"{$value}\" leads out of the project");
        }

        if ($names === []) {
            throw InvalidSettings::because($file, "{$setting} \"{$value}\" names no path");
        }

        return implode('/', $names);
    }
}
