<?php

declare(strict_types=1);

use Nexus\Project\BoundedCommand;
use Nexus\Project\CommandStopped;

it('stops a command that runs longer than the timeout', function (): void {
    $command = new BoundedCommand(timeoutSeconds: 0.5);
    $startedAt = hrtime(true);

    expect(fn() => $command->run([PHP_BINARY, '-r', 'sleep(10);'], sys_get_temp_dir()))
        ->toThrow(CommandStopped::class, 'The command did not finish in 0.5 seconds.')
        ->and((hrtime(true) - $startedAt) / 1e9)->toBeLessThan(5.0);
});

it('returns the finished process whether it succeeded or not', function (): void {
    $process = new BoundedCommand(timeoutSeconds: 5.0)->run([PHP_BINARY, '-r', 'fwrite(STDERR, "broken"); exit(3);'], sys_get_temp_dir());

    expect($process->getExitCode())->toBe(3)
        ->and($process->getErrorOutput())->toBe('broken');
});

it('hands the command what it reads from its standard input', function (): void {
    $process = new BoundedCommand(timeoutSeconds: 5.0)->run([PHP_BINARY, '-r', 'echo strtoupper(stream_get_contents(STDIN));'], sys_get_temp_dir(), input: "nexus\n");

    expect($process->getOutput())->toBe("NEXUS\n");
});

it('describes why it stopped a named command', function (): void {
    expect(CommandStopped::printedTooMuch(1.0)->describe('git diff'))
        ->toBe('git diff printed more than 1 MiB of output and was stopped.');
});
