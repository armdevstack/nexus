<?php

declare(strict_types=1);

use Nexus\Laravel\ConfigRead;
use Nexus\Php\PhpFileParser;

/**
 * @return list<string> each config key the statements read, as "key:line", with "*" after a
 *                      key that is only the start of the key read
 */
function configReadsIn(string $statements): array
{
    $code = "<?php\n\nnamespace App;\n\nuse Illuminate\\Support\\Facades\\Config;\n\n{$statements}\n";

    return array_map(
        static fn(ConfigRead $read): string => $read->key . ($read->isPrefix ? '*' : '') . ":{$read->line}",
        services()->configReads()->in(new PhpFileParser()->parseCode($code)),
    );
}

it('finds the config keys code reads, in each way Laravel offers', function (string $statements, array $expected): void {
    expect(configReadsIn($statements))->toBe($expected);
})->with([
    'the helper' => ["config('app.name');\n\\config('app.url', 'http://localhost');", ['app.name:7', 'app.url:8']],
    'the facade' => ["Config::get('mail.from');\nConfig::string('mail.driver');\n\\Config::boolean('app.debug');", ['mail.from:7', 'mail.driver:8', 'app.debug:9']],
    'the repository' => ["config()->get('queue.default');\napp('config')->integer('queue.retries');", ['queue.default:7', 'queue.retries:8']],
    'several keys at once' => ["Config::getMany(['app.name', 'app.url' => 'http://localhost']);", ['app.name:7', 'app.url:7']],
    'a key built at runtime' => ["config(\"services.{\$name}.key\");\nconfig('cache.stores.' . \$store);\nconfig(\$key);\nConfig::all();", ['services.*:7', 'cache.stores.*:8', '*:9', '*:10']],
    'a key formatted at runtime' => ["config(sprintf('firefly.types.%s.%s', \$a, \$b));\nconfig(sprintf('%s.name', \$file));", ['firefly.types.*:7', '*:8']],
    'reads inside closures' => ["\$read = fn () => config('app.locale');", ['app.locale:7']],
]);

it('leaves out calls that set config or read something else', function (): void {
    expect(configReadsIn("config(['app.name' => 'Nexus']);\nConfig::set('app.url', 'x');\nconfig();\n\$this->config('app.name');\nconfig_path('app.php');\napp('cache')->get('app.name');"))->toBe([]);
});

it('tells whether a change to a key can change what a read returns, and whether it surely does', function (string $read, bool $isPrefix, string $changed, bool $reads, bool $holds): void {
    $configRead = new ConfigRead($read, $isPrefix, 1);

    expect([$configRead->reads($changed), $configRead->holds($changed)])->toBe([$reads, $holds]);
})->with([
    'the same key' => ['app.name', false, 'app.name', true, true],
    'a key inside the one read' => ['database.connections', false, 'database.connections.mysql.host', true, true],
    'the key around the one read' => ['database.connections.mysql.host', false, 'database', true, false],
    'another key' => ['app.name', false, 'app.url', false, false],
    'a key that only starts the same' => ['app.name', false, 'app.names', false, false],
    'a key the runtime key can be' => ['services.', true, 'services.stripe.key', true, false],
    'the file around a runtime key' => ['services.', true, 'services', true, false],
    'another file than a runtime key' => ['services.', true, 'mail.from', false, false],
    'any key, for a key nothing is written of' => ['', true, 'mail.from', true, false],
]);
