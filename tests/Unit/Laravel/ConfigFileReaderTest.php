<?php

declare(strict_types=1);

use Nexus\Laravel\ConfigValue;
use Nexus\Laravel\ConfigValues;

/**
 * @return array<string, string>|null each value as "key" => "code:line"
 */
function configValues(?ConfigValues $values): ?array
{
    return $values === null ? null : array_map(static fn(ConfigValue $value): string => "{$value->code}:{$value->line}", $values->values);
}

it('names a config file by the key Laravel loads it as', function (string $path, ?string $key): void {
    expect(services()->configFileReader()->key($path))->toBe($key);
})->with([
    ['config/app.php', 'app'],
    ['config/services/mail.php', 'services.mail'],
    ['config/app.json', null],
    ['app/config.php', null],
]);

it('reads each value of the array a config file returns at its key in dot notation', function (): void {
    $values = services()->configFileReader()->read(<<<'PHP'
        <?php

        use Illuminate\Support\Str;

        // The connections.
        return [
            'default' => env('DB_CONNECTION', 'sqlite'),
            'connections' => [
                'mysql' => [
                    'host' => env('DB_HOST', '127.0.0.1'),
                    'port' => 3306,
                ],
            ],
            'providers' => [App\Providers\AppServiceProvider::class],
            'empty' => [],
            'prefix' => Str::slug('app') . '_',
            ...$extra,
        ];
        PHP, 'database');

    expect(configValues($values))->toBe([
        'database' => "['default' => \\env('DB_CONNECTION', 'sqlite'), 'connections' => ['mysql' => ['host' => \\env('DB_HOST', '127.0.0.1'), 'port' => 3306]], 'providers' => [\\App\\Providers\\AppServiceProvider::class], 'empty' => [], 'prefix' => \\Illuminate\\Support\\Str::slug('app') . '_', ...\$extra]:6",
    ]);
});

it('reads the values of an array with written keys one by one, and any other value as one', function (): void {
    $values = services()->configFileReader()->read(<<<'PHP'
        <?php

        use Illuminate\Support\Str;

        return [
            'default' => env('DB_CONNECTION', 'sqlite'), // The default.
            'connections' => [
                'mysql' => [
                    'host' => env('DB_HOST', '127.0.0.1'),
                    'port' => 3306,
                ],
            ],
            'providers' => [App\Providers\AppServiceProvider::class],
            'empty' => [],
            'prefix' => Str::slug('app') . '_',
            0 => 'first',
        ];
        PHP, 'database');

    expect(configValues($values))->toBe([
        'database.default' => "\\env('DB_CONNECTION', 'sqlite'):6",
        'database.connections.mysql.host' => "\\env('DB_HOST', '127.0.0.1'):9",
        'database.connections.mysql.port' => '3306:10',
        'database.providers' => '[\App\Providers\AppServiceProvider::class]:13',
        'database.empty' => '[]:14',
        'database.prefix' => "\\Illuminate\\Support\\Str::slug('app') . '_':15",
        'database.0' => "'first':16",
    ])->and($values?->other)->toBe([]);
});

it('keeps the code of every other statement, which can compute any value', function (): void {
    $values = services()->configFileReader()->read(<<<'PHP'
        <?php

        declare(strict_types=1);

        $host = env('DB_HOST');

        return ['host' => $host];
        PHP, 'database');

    expect(configValues($values))->toBe(['database.host' => '$host:7'])
        ->and($values?->other)->toBe(['declare (strict_types=1);', "\$host = \\env('DB_HOST');"]);
});

it('reads nothing from a file that does not parse or returns nothing', function (string $code): void {
    expect(services()->configFileReader()->read($code, 'app'))->toBeNull();
})->with([
    'a syntax error' => ["<?php\n\nreturn [\n"],
    'no return' => ["<?php\n\n\$config = ['name' => 'app'];\n"],
]);
