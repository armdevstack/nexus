<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\SourceLocation;

it('notes what a check could not check, and why, at the line the doubt names', function (): void {
    $diagnostics = new Diagnostics();
    $scope = $diagnostics->scope('nullable-column-property');
    $doubt = new Doubt('Cannot read the doc comment.', new SourceLocation('app/Models/Post.php', 5));

    $scope->notChecked('posts.summary', $doubt);
    $scope->notChecked('posts.title', $doubt, 'App\Http\Resources\PostResource');

    expect(describeDiagnostics($diagnostics->all()))->toBe([
        'nullable-column-property app/Models/Post.php:5: posts.summary is not checked. Cannot read the doc comment.',
        'nullable-column-property app/Models/Post.php:5: posts.title is not checked in App\Http\Resources\PostResource. Cannot read the doc comment.',
    ]);
});
