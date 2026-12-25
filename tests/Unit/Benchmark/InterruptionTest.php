<?php

declare(strict_types=1);

use Nexus\Benchmark\Interruption;

it('stops the replay at the first signal and exits at once at the second', function (): void {
    $interruption = new Interruption();

    expect($interruption->exitCode())->toBeNull()
        ->and($interruption->receive(2))->toBeFalse()
        ->and($interruption->exitCode())->toBe(130)
        ->and($interruption->receive(15))->toBe(143)
        ->and($interruption->exitCode())->toBe(130);
});
