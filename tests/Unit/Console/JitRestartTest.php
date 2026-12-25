<?php

declare(strict_types=1);

use Nexus\Console\JitRestart;
use Nexus\Project\BoundedCommand;
use Symfony\Component\Process\Process;

/**
 * Runs a script that restarts as bin/nexus does, then prints whether the JIT is on, its
 * arguments and its input, and exits with 7.
 *
 * @param array<string, string|false> $environment as BoundedCommand::run() takes it
 */
function runJitProbe(array $environment): Process
{
    $root = temporaryDirectory();
    $autoload = var_export(dirname(__DIR__, 3) . '/vendor/autoload.php', true);
    writeFiles($root, ['probe.php' => <<<PHP
        <?php

        require {$autoload};

        new Nexus\Console\JitRestart()->restart(\$argv);
        \$status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
        echo is_array(\$status) && (\$status['jit']['on'] ?? false) ? 'on' : 'off', ' ', implode(',', array_slice(\$argv, 1)), ' ', trim((string) fgets(STDIN));

        exit(7);
        PHP]);

    try {
        // The settings of the test run itself are left out: the script starts as a user starts it.
        return new BoundedCommand(timeoutSeconds: 30.0)->run([PHP_BINARY, "{$root}/probe.php", 'first', 'second argument'], $root, $environment, "typed\n");
    } finally {
        removeDirectory($root);
    }
}

it('asks for a restart only when NEXUS_JIT is 1, and not in the process it restarted', function (string|false $asked, string|false $restarted, bool $expected): void {
    $kept = [getenv('NEXUS_JIT'), getenv('NEXUS_JIT_RESTARTED')];
    putenv($asked === false ? 'NEXUS_JIT' : "NEXUS_JIT={$asked}");
    putenv($restarted === false ? 'NEXUS_JIT_RESTARTED' : "NEXUS_JIT_RESTARTED={$restarted}");

    try {
        expect(new JitRestart()->isAsked())->toBe($expected);
    } finally {
        putenv($kept[0] === false ? 'NEXUS_JIT' : "NEXUS_JIT={$kept[0]}");
        putenv($kept[1] === false ? 'NEXUS_JIT_RESTARTED' : "NEXUS_JIT_RESTARTED={$kept[1]}");
    }
})->with([
    'not set' => [false, false, false],
    'set to 1' => ['1', false, true],
    'set to 0' => ['0', false, false],
    'set to another word' => ['true', false, false],
    'in the restarted process' => ['1', '1', false],
]);

it('restarts with the settings of the JIT before the script and its arguments', function (): void {
    expect(new JitRestart()->command(['bin/nexus', 'check', 'my project']))->toBe([
        '-d', 'opcache.enable_cli=1',
        '-d', 'opcache.jit=tracing',
        '-d', 'opcache.jit_buffer_size=64M',
        'bin/nexus', 'check', 'my project',
    ]);
});

it('tells why a PHP cannot restart with the JIT on, and finds that it can only where the JIT turns on', function (): void {
    $obstacle = new JitRestart()->obstacle();
    $keepsOff = 'this PHP keeps the JIT off, as it does beside an extension such as Xdebug or PCOV';

    expect($obstacle)->toBeIn([null, 'this PHP has no OPcache', 'this PHP has no pcntl extension to start again with', $keepsOff]);

    if (extension_loaded('Zend OPcache') && function_exists('pcntl_exec') && (extension_loaded('xdebug') || extension_loaded('pcov'))) {
        expect($obstacle)->toBe($keepsOff);
    }
});

it('leaves a run that does not ask for the JIT as it is', function (): void {
    $process = runJitProbe(['NEXUS_JIT' => false, 'NEXUS_JIT_RESTARTED' => false]);

    expect($process->getOutput())->toEndWith(' first,second argument typed')
        ->and($process->getErrorOutput())->toBe('')
        ->and($process->getExitCode())->toBe(7);
});

it('restarts a run that asks for the JIT, with its arguments, input and exit code, or says why it cannot', function (): void {
    $process = runJitProbe(['NEXUS_JIT' => '1', 'NEXUS_JIT_RESTARTED' => false]);
    $obstacle = new JitRestart()->obstacle();

    expect($process->getExitCode())->toBe(7)
        ->and($process->getOutput())->toEndWith(' first,second argument typed')
        ->and($process->getErrorOutput())->toBe($obstacle === null ? '' : "Nexus for Laravel runs without the JIT that NEXUS_JIT asks for: {$obstacle}.\n");

    if ($obstacle === null) {
        expect($process->getOutput())->toStartWith('on ');
    }
});
