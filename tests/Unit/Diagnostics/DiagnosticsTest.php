<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Graph\SourceLocation;

it('lists warnings first, then by source, file and line number, each problem once', function (): void {
    $diagnostics = new Diagnostics();
    $diagnostics->notice('models', 'Unreadable table', new SourceLocation('app/Models/Post.php', 10));
    $diagnostics->notice('models', 'Unreadable table', new SourceLocation('app/Models/Post.php', 9));
    $diagnostics->notice('models', 'Unreadable table', new SourceLocation('app/Models/Post.php', 100));
    $diagnostics->notice('models', 'Unreadable table', new SourceLocation('app/Models/Post.php', 9));
    $diagnostics->notice('migrations', 'Unreadable name', new SourceLocation('database/migrations/a.php', 2));
    $diagnostics->notice('models', 'No table', null);
    $diagnostics->warning('routes', 'artisan failed');

    expect(array_map(
        static fn(Diagnostic $diagnostic): string => "{$diagnostic->severity->value} {$diagnostic->source} {$diagnostic->location}: {$diagnostic->message}",
        $diagnostics->all(),
    ))->toBe([
        'warning routes : artisan failed',
        'notice migrations database/migrations/a.php:2: Unreadable name',
        'notice models : No table',
        'notice models app/Models/Post.php:9: Unreadable table',
        'notice models app/Models/Post.php:10: Unreadable table',
        'notice models app/Models/Post.php:100: Unreadable table',
    ]);
});
