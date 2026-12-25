<?php

declare(strict_types=1);

namespace Nexus\Console;

use Symfony\Component\Process\Exception\ExceptionInterface as ProcessExceptionInterface;
use Symfony\Component\Process\Process;

/**
 * Restarts PHP with OPcache and its JIT compiler on, when the environment asks for it with
 * `NEXUS_JIT=1`. Nexus spends most of a run parsing PHP, which the JIT makes about two fifths
 * faster, but PHP turns OPcache on for the command line only as it starts, so a run that is to
 * have it must start again. The restart replaces the process, keeping its input, output,
 * environment and exit code; the php.ini files apply as before, but settings given on the
 * command line with `-d` are not kept, which is why nothing restarts unasked.
 */
final readonly class JitRestart
{
    /**
     * The environment variable that asks for the restart, with the value `1`.
     */
    public const string VARIABLE = 'NEXUS_JIT';

    /**
     * Set for the restarted process, which must not restart again.
     */
    private const string RESTARTED = 'NEXUS_JIT_RESTARTED';

    /**
     * The settings the restart turns the JIT on with. The buffer holds the compiled code of a
     * run with room to spare.
     */
    private const array SETTINGS = ['opcache.enable_cli=1', 'opcache.jit=tracing', 'opcache.jit_buffer_size=64M'];

    /**
     * Prints 1 when the JIT compiles the PHP that runs it.
     */
    private const string PROBE = 'echo (int) (opcache_get_status(false)["jit"]["on"] ?? false);';

    private const float PROBE_SECONDS = 10.0;

    /**
     * Restarts the running script with the JIT on when the environment asks for it and this
     * PHP can do it; else returns, and the run goes on as it is. Asked of a PHP that cannot,
     * it says why on the error output.
     *
     * @param list<string> $arguments the script and its arguments, as PHP gives them in `argv`
     */
    public function restart(array $arguments): void
    {
        if (! $this->isAsked() || $this->isOn()) {
            return;
        }

        $obstacle = $this->obstacle();

        if ($obstacle === null) {
            putenv(self::RESTARTED . '=1');
            // Returns only when the restart failed.
            pcntl_exec(PHP_BINARY, $this->command($arguments));
            $obstacle = 'PHP could not start again';
        }

        fwrite(STDERR, 'Nexus for Laravel runs without the JIT that ' . self::VARIABLE . " asks for: {$obstacle}.\n");
    }

    /**
     * Whether the JIT compiles this run: after the restart, or by the settings of this PHP.
     */
    public function isOn(): bool
    {
        $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
        $jit = is_array($status) ? ($status['jit'] ?? null) : null;

        return is_array($jit) && ($jit['on'] ?? false) === true;
    }

    /**
     * Whether the environment asks for the restart, and this process is not one already
     * restarted for it.
     */
    public function isAsked(): bool
    {
        return getenv(self::VARIABLE) === '1' && getenv(self::RESTARTED) === false;
    }

    /**
     * The arguments PHP restarts with: the settings of the JIT, then the script and its own
     * arguments as they were.
     *
     * @param list<string> $arguments the script and its arguments
     *
     * @return list<string>
     */
    public function command(array $arguments): array
    {
        $settings = [];

        foreach (self::SETTINGS as $setting) {
            array_push($settings, '-d', $setting);
        }

        return [...$settings, ...$arguments];
    }

    /**
     * Why this PHP cannot restart with the JIT on; null when it can. PHP turns the JIT off,
     * with a warning, beside any extension that runs the code itself, such as Xdebug or PCOV,
     * so a PHP started with the settings is asked whether the JIT is on before the run
     * restarts.
     */
    public function obstacle(): ?string
    {
        return match (true) {
            ! extension_loaded('Zend OPcache') => 'this PHP has no OPcache',
            ! function_exists('pcntl_exec') => 'this PHP has no pcntl extension to start again with',
            ! $this->turnsOn() => 'this PHP keeps the JIT off, as it does beside an extension such as Xdebug or PCOV',
            default => null,
        };
    }

    /**
     * Whether a PHP started with the settings of the JIT compiles with it, asked of one that
     * runs a line of code and prints nothing else.
     */
    private function turnsOn(): bool
    {
        $probe = new Process([PHP_BINARY, ...$this->command(['-r', self::PROBE])], timeout: self::PROBE_SECONDS);

        try {
            $probe->run();
        } catch (ProcessExceptionInterface) {
            return false;
        }

        return $probe->getOutput() === '1';
    }
}
