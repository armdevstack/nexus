<?php

declare(strict_types=1);

use Nexus\Check\CheckSettings;
use Nexus\Check\InvalidSettings;
use Nexus\Project\PathPatterns;

/**
 * Reads the settings of `check` from a project with the files, or gives the message they are
 * refused with, the root of the project shown as `<root>`.
 *
 * @param array<string, string> $files path relative to the project => contents
 */
function checkSettings(array $files, ?Closure $prepare = null): CheckSettings|string
{
    $root = temporaryProject($files);

    try {
        $prepare?->__invoke($root);

        return services()->settingsFile()->read(services()->projectLoader()->load($root), services()->checker()->names());
    } catch (InvalidSettings $exception) {
        return str_replace(realpath($root) ?: $root, '<root>', $exception->getMessage());
    } finally {
        removeDirectory($root);
    }
}

it('gives the defaults to a project without settings', function (): void {
    expect(checkSettings([]))->toEqual(new CheckSettings());
});

it('reads the checks to skip, the paths whose findings to leave out, the baseline and whether a stale one fails', function (): void {
    $settings = checkSettings(['nexus.json' => json_encode(['check' => [
        'skip-checks' => ['nullable-column-property', 'missing-timestamp-column', 'nullable-column-property'],
        'skip-paths' => ['app/Legacy', './app/Models/Archived*.php', 'app//Http/./Resources/V1/'],
        'baseline' => './build/nexus-baseline.json',
        'fail-on-resolved' => true,
    ]], JSON_THROW_ON_ERROR)]);

    expect($settings)->toEqual(new CheckSettings(
        ['nullable-column-property', 'missing-timestamp-column'],
        new PathPatterns(['app/Legacy', 'app/Models/Archived*.php', 'app/Http/Resources/V1']),
        'build/nexus-baseline.json',
        true,
    ));
});

it('takes an empty file object and an empty check object for the defaults', function (string $json): void {
    expect(checkSettings(['nexus.json' => $json]))->toEqual(new CheckSettings());
})->with(['{}', '{"check": {}}', '{"check": {"skip-checks": [], "skip-paths": []}}']);

it('refuses settings it does not know or cannot use, and says why', function (string $json, string $reason): void {
    expect(checkSettings(['nexus.json' => $json]))->toBe("Cannot use the settings in <root>/nexus.json: {$reason}.");
})->with([
    'a list' => ['["check"]', 'it holds no JSON object'],
    'text' => ['"check"', 'it holds no JSON object'],
    'an unknown setting' => ['{"checks": {}}', 'there is no setting "checks"; the settings are check, rules'],
    'an unknown setting of check' => ['{"check": {"skip": ["a"]}}', 'there is no setting "skip" in check; the settings in check are skip-checks, skip-paths, baseline, fail-on-resolved'],
    'a check that is no object' => ['{"check": ["skip-checks"]}', 'check is not an object'],
    'checks that are no list' => ['{"check": {"skip-checks": "nullable-column-property"}}', 'check.skip-checks is not a list of text'],
    'a check that is no text' => ['{"check": {"skip-checks": [1]}}', 'check.skip-checks is not a list of text'],
    'a check that does not exist' => ['{"check": {"skip-checks": ["nullable-columns"]}}', 'check.skip-checks names no check "nullable-columns"; the checks are '
        . 'nullable-column-accessor, nullable-column-property, dropped-column-fillable, dropped-column-default, renamed-column-cast, '
        . 'missing-timestamp-column, missing-soft-delete-column, missing-relation-key-column, dropped-column-resource'],
    'paths that are no list' => ['{"check": {"skip-paths": {"a": "app"}}}', 'check.skip-paths is not a list of text'],
    'an absolute path' => ['{"check": {"skip-paths": ["/app/Legacy"]}}', 'check.skip-paths "/app/Legacy" is not relative to the project'],
    'a Windows path' => ['{"check": {"skip-paths": ["C:app"]}}', 'check.skip-paths "C:app" is not relative to the project'],
    'a path out of the project' => ['{"check": {"skip-paths": ["app/../../shared"]}}', 'check.skip-paths "app/../../shared" leads out of the project'],
    'an empty path' => ['{"check": {"skip-paths": ["./"]}}', 'check.skip-paths "./" names no path'],
    'a baseline that is no text' => ['{"check": {"baseline": null}}', 'check.baseline is not text'],
    'a baseline out of the project' => ['{"check": {"baseline": "../nexus-baseline.json"}}', 'check.baseline "../nexus-baseline.json" leads out of the project'],
    'a rule that is no boolean' => ['{"check": {"fail-on-resolved": "yes"}}', 'check.fail-on-resolved is not true or false'],
]);

it('refuses a file it cannot read as JSON', function (): void {
    expect(checkSettings(['nexus.json' => '{"check": ']))->toStartWith('Cannot read the settings in <root>/nexus.json: it is not valid JSON: syntax error')
        ->and(checkSettings(['nexus.json' => '{"check": {"skip-paths": [[[[["app"]]]]]}}']))->toBe('Cannot read the settings in <root>/nexus.json: it nests deeper than its format.')
        ->and(checkSettings(['nexus.json' => '{"check": {"skip-paths": [["app"]]}}']))->toBe('Cannot use the settings in <root>/nexus.json: check.skip-paths is not a list of text.');
});

it('refuses settings that are a symbolic link out of the project', function (): void {
    $outside = temporaryDirectory();
    file_put_contents("{$outside}/nexus.json", '{}');

    try {
        expect(checkSettings([], static fn(string $root): bool => symlink("{$outside}/nexus.json", "{$root}/nexus.json")))
            ->toBe('Cannot read the settings in <root>/nexus.json: it leads outside the project.');
    } finally {
        removeDirectory($outside);
    }
});

it('refuses a baseline in a directory that is a symbolic link out of the project, where writing it would replace a file elsewhere', function (): void {
    $outside = temporaryDirectory();

    try {
        expect(checkSettings(['nexus.json' => '{"check": {"baseline": "build/nexus-baseline.json"}}'], static fn(string $root): bool => symlink($outside, "{$root}/build")))
            ->toBe('Cannot use the settings in <root>/nexus.json: check.baseline "build/nexus-baseline.json" leads outside the project.');
    } finally {
        removeDirectory($outside);
    }
});
