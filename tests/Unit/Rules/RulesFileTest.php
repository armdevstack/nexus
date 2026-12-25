<?php

declare(strict_types=1);

use Nexus\Check\InvalidSettings;
use Nexus\Project\JsonFile;
use Nexus\Rules\Pattern;
use Nexus\Rules\RouteSelector;
use Nexus\Rules\Rule;
use Nexus\Rules\RulesFile;

/**
 * Reads the rules of a project whose nexus.json holds the JSON, or gives the message they are
 * refused with, the root of the project shown as `<root>`.
 *
 * @return list<Rule>|string
 */
function projectRules(?string $json): array|string
{
    $root = temporaryProject($json === null ? [] : ['nexus.json' => $json]);

    try {
        return new RulesFile(new JsonFile())->read(services()->projectLoader()->load($root));
    } catch (InvalidSettings $exception) {
        return str_replace(realpath($root) ?: $root, '<root>', $exception->getMessage());
    } finally {
        removeDirectory($root);
    }
}

it('reads no rules from a project without settings, or whose settings set none', function (?string $json): void {
    expect(projectRules($json))->toBe([]);
})->with([
    'no file' => [null],
    'no rules' => ['{"check": {"skip-paths": ["app/Legacy"]}}'],
    'an empty list' => ['{"rules": []}'],
]);

it('reads each rule: the routes it is about and the middleware it requires', function (): void {
    $rules = projectRules(json_encode(['rules' => [
        [
            'name' => 'user-writes-need-a-policy',
            'routes' => ['uri' => ['admin/*'], 'methods' => ['post', 'DELETE'], 'middleware' => ['web'], 'writes' => ['App\Models\User', 'roles'], 'uses' => ['invoices']],
            'require' => ['middleware' => ['auth'], 'any-middleware' => ['can:*', 'role:admin']],
        ],
        ['name' => 'everything is authenticated', 'require' => ['middleware' => ['auth']]],
        ['name' => 'writes are authorized', 'routes' => ['writes' => ['users']], 'require' => ['authorization' => true]],
    ]], JSON_THROW_ON_ERROR));

    expect($rules)->toEqual([
        new Rule(
            'user-writes-need-a-policy',
            new RouteSelector([new Pattern('admin/*')], ['POST', 'DELETE'], [new Pattern('web')], ['App\Models\User', 'roles'], ['invoices']),
            [new Pattern('auth')],
            [new Pattern('can:*'), new Pattern('role:admin')],
        ),
        new Rule('everything is authenticated', new RouteSelector(), [new Pattern('auth')]),
        new Rule('writes are authorized', new RouteSelector(writes: ['users']), authorization: true),
    ]);
});

it('refuses rules it cannot read as written, with the reason', function (string $json, string $reason): void {
    expect(projectRules($json))->toBe("Cannot use the settings in <root>/nexus.json: {$reason}.");
})->with([
    'rules that are no list' => ['{"rules": {"name": "a"}}', 'rules is not a list of rules'],
    'a rule that is no object' => ['{"rules": ["auth"]}', 'rule 1 is not an object'],
    'a rule without a name' => ['{"rules": [{"require": {"middleware": ["auth"]}}]}', 'rule 1 has no name, which is text on one line'],
    'a name that is no text' => ['{"rules": [{"name": 7, "require": {"middleware": ["auth"]}}]}', 'rule 1 has no name, which is text on one line'],
    'a name on two lines' => ['{"rules": [{"name": "a\nb", "require": {"middleware": ["auth"]}}]}', 'rule 1 has no name, which is text on one line'],
    'two rules of one name' => ['{"rules": [{"name": "a", "require": {"middleware": ["auth"]}}, {"name": "a", "require": {"middleware": ["web"]}}]}', 'two rules are named "a"'],
    'a setting a rule does not have' => ['{"rules": [{"name": "a", "requires": {}}]}', 'there is no setting "requires" in rule 1; the settings there are name, routes, require'],
    'a part of the routes it does not have' => ['{"rules": [{"name": "a", "routes": {"path": ["x"]}, "require": {"middleware": ["auth"]}}]}', 'there is no setting "path" in routes of the rule "a"; the settings there are uri, methods, middleware, writes, uses'],
    'routes that are no object' => ['{"rules": [{"name": "a", "routes": ["admin/*"], "require": {"middleware": ["auth"]}}]}', 'routes of the rule "a" is not an object'],
    'a part that is no list of text' => ['{"rules": [{"name": "a", "routes": {"uri": "admin/*"}, "require": {"middleware": ["auth"]}}]}', 'uri in routes of the rule "a" is not a list of text'],
    'an empty text' => ['{"rules": [{"name": "a", "routes": {"writes": [""]}, "require": {"middleware": ["auth"]}}]}', 'writes in routes of the rule "a" is not a list of text'],
    'a method HTTP does not have' => ['{"rules": [{"name": "a", "routes": {"methods": ["SEND"]}, "require": {"middleware": ["auth"]}}]}', 'SEND in routes of the rule "a" is no HTTP method; the methods are GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS'],
    'a rule that requires nothing' => ['{"rules": [{"name": "a", "routes": {"uri": ["admin/*"]}}]}', 'the rule "a" requires nothing; give require.middleware, require.any-middleware or require.authorization'],
    'an authorization that is no flag' => ['{"rules": [{"name": "a", "require": {"authorization": "yes"}}]}', 'authorization in require of the rule "a" is not true or false'],
    'an authorization turned off, and nothing else' => ['{"rules": [{"name": "a", "require": {"authorization": false}}]}', 'the rule "a" requires nothing; give require.middleware, require.any-middleware or require.authorization'],
    'a requirement it does not have' => ['{"rules": [{"name": "a", "require": {"policy": true}}]}', 'there is no setting "policy" in require of the rule "a"; the settings there are middleware, any-middleware, authorization'],
]);

it('refuses a file it cannot read as JSON', function (): void {
    expect(projectRules('{"rules": '))->toStartWith('Cannot read the settings in <root>/nexus.json: it is not valid JSON');
});
