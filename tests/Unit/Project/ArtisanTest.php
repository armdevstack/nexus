<?php

declare(strict_types=1);

use Nexus\Project\Artisan;
use Nexus\Project\ArtisanFailed;
use Nexus\Project\BoundedCommand;

it('stops a command that prints more than the output limit', function (): void {
    $project = temporaryProject([
        'artisan' => "<?php\n\nwhile (true) {\n    echo str_repeat('x', 65536);\n    usleep(10000);\n}\n",
    ]);
    $artisan = new Artisan(new BoundedCommand(timeoutSeconds: 5.0, outputLimitBytes: BoundedCommand::MEBIBYTE));
    $startedAt = hrtime(true);

    try {
        expect(fn(): string => $artisan->run(services()->projectLoader()->load($project), 'route:list'))
            ->toThrow(ArtisanFailed::class, 'artisan route:list printed more than 1 MiB of output and was stopped.')
            ->and((hrtime(true) - $startedAt) / 1e9)->toBeLessThan(4.0);
    } finally {
        removeDirectory($project);
    }
});
