<?php

declare(strict_types=1);

namespace Nexus\Rules;

use Nexus\Check\InvalidSettings;
use Nexus\Check\SettingsFile;
use Nexus\Project\JsonFile;
use Nexus\Project\Project;
use Nexus\Project\UnreadableJson;

/**
 * Reads the rules a project commits in `nexus.json` at its root, beside the settings of
 * `check`: `{"rules": [{"name": "...", "routes": {"uri": [...], "methods": [...],
 * "middleware": [...], "writes": [...], "uses": [...]}, "require": {"middleware": [...],
 * "any-middleware": [...], "authorization": true}}]}`. A rule Nexus cannot read as written stops the run with the
 * reason, since a rule read wrong would pass routes it is there to stop.
 */
final readonly class RulesFile
{
    private const array RULE_SETTINGS = ['name', 'routes', 'require'];

    private const array ROUTE_SETTINGS = ['uri', 'methods', 'middleware', 'writes', 'uses'];

    private const array REQUIRE_SETTINGS = ['middleware', 'any-middleware', 'authorization'];

    private const array METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    /**
     * Built on the reader that keeps a hostile file from blocking or filling the memory.
     */
    public function __construct(
        private JsonFile $json,
    ) {}

    /**
     * @return list<Rule> the rules of the project, in the order it writes them; none when it
     *                    has no settings file, or the file sets no rules
     *
     * @throws InvalidSettings
     */
    public function read(Project $project): array
    {
        $file = $project->path(SettingsFile::NAME);

        if (! file_exists($file) && ! is_link($file)) {
            return [];
        }

        if (file_exists($file) && ! $project->contains($file)) {
            throw InvalidSettings::linkedOutside($file);
        }

        try {
            $data = $this->json->read($file, SettingsFile::MEBIBYTES, SettingsFile::DEPTH);
        } catch (UnreadableJson $exception) {
            throw InvalidSettings::unreadable($file, $exception);
        }

        $rules = is_array($data) ? ($data['rules'] ?? []) : null;

        if (! is_array($rules) || ! array_is_list($rules)) {
            throw InvalidSettings::because($file, 'rules is not a list of rules');
        }

        return $this->rules($file, $rules);
    }

    /**
     * @param list<mixed> $written
     *
     * @return list<Rule>
     *
     * @throws InvalidSettings
     */
    private function rules(string $file, array $written): array
    {
        $rules = [];

        foreach ($written as $position => $one) {
            $rule = $this->rule($file, $one, 'rule ' . ($position + 1));

            if (isset($rules[$rule->name])) {
                throw InvalidSettings::because($file, "two rules are named \"{$rule->name}\"");
            }

            $rules[$rule->name] = $rule;
        }

        return array_values($rules);
    }

    /**
     * @param string $in the rule as the reasons name it until its name is known
     *
     * @throws InvalidSettings
     */
    private function rule(string $file, mixed $written, string $in): Rule
    {
        $rule = $this->object($file, $written, $in, self::RULE_SETTINGS);
        $name = $rule['name'] ?? null;

        if (! is_string($name) || trim($name) === '' || preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            throw InvalidSettings::because($file, "{$in} has no name, which is text on one line");
        }

        $in = "the rule \"{$name}\"";
        $routes = $this->object($file, $rule['routes'] ?? [], "routes of {$in}", self::ROUTE_SETTINGS);
        $require = $this->object($file, $rule['require'] ?? [], "require of {$in}", self::REQUIRE_SETTINGS);
        $required = $this->patterns($file, $require, 'middleware', "require of {$in}");
        $anyOf = $this->patterns($file, $require, 'any-middleware', "require of {$in}");

        $authorization = $require['authorization'] ?? false;

        if (! is_bool($authorization)) {
            throw InvalidSettings::because($file, "authorization in require of {$in} is not true or false");
        }

        if ($required === [] && $anyOf === [] && ! $authorization) {
            throw InvalidSettings::because($file, "{$in} requires nothing; give require.middleware, require.any-middleware or require.authorization");
        }

        return new Rule($name, new RouteSelector(
            $this->patterns($file, $routes, 'uri', "routes of {$in}"),
            $this->methods($file, $routes, $in),
            $this->patterns($file, $routes, 'middleware', "routes of {$in}"),
            $this->texts($file, $routes, 'writes', "routes of {$in}"),
            $this->texts($file, $routes, 'uses', "routes of {$in}"),
        ), $required, $anyOf, $authorization);
    }

    /**
     * @param list<string> $settings the settings the object may hold
     *
     * @return array<array-key, mixed>
     *
     * @throws InvalidSettings
     */
    private function object(string $file, mixed $data, string $name, array $settings): array
    {
        // An empty object decodes to an empty array, the same as an empty list.
        if (! is_array($data) || ($data !== [] && array_is_list($data))) {
            throw InvalidSettings::because($file, "{$name} is not an object");
        }

        $unknown = array_values(array_diff(array_map(strval(...), array_keys($data)), $settings));

        if ($unknown !== []) {
            throw InvalidSettings::because($file, "there is no setting \"{$unknown[0]}\" in {$name}; the settings there are " . implode(', ', $settings));
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $object
     *
     * @return list<string> the texts of a list setting, none when it is left out
     *
     * @throws InvalidSettings
     */
    private function texts(string $file, array $object, string $setting, string $in): array
    {
        $values = $object[$setting] ?? [];
        $texts = is_array($values) && array_is_list($values) ? array_filter($values, static fn(mixed $value): bool => is_string($value) && $value !== '') : [];

        if (! is_array($values) || count($texts) !== count($values)) {
            throw InvalidSettings::because($file, "{$setting} in {$in} is not a list of text");
        }

        return array_values($texts);
    }

    /**
     * @param array<array-key, mixed> $object
     *
     * @return list<Pattern>
     *
     * @throws InvalidSettings
     */
    private function patterns(string $file, array $object, string $setting, string $in): array
    {
        return array_map(static fn(string $text): Pattern => new Pattern($text), $this->texts($file, $object, $setting, $in));
    }

    /**
     * @param array<array-key, mixed> $routes
     *
     * @return list<string> the HTTP methods, uppercase
     *
     * @throws InvalidSettings
     */
    private function methods(string $file, array $routes, string $in): array
    {
        $methods = array_map(strtoupper(...), $this->texts($file, $routes, 'methods', "routes of {$in}"));
        $unknown = array_values(array_diff($methods, self::METHODS));

        if ($unknown !== []) {
            throw InvalidSettings::because($file, "{$unknown[0]} in routes of {$in} is no HTTP method; the methods are " . implode(', ', self::METHODS));
        }

        return $methods;
    }
}
