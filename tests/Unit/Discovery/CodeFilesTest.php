<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;

it('lists the files of the classes, the traits and the routes files, each once, and reports one outside the project', function (): void {
    $outside = temporaryDirectory();
    file_put_contents("{$outside}/stolen.php", "<?php\n");
    $root = temporaryProject([
        'app/Http/Controllers/PostController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nclass PostController {}\n\nclass DraftController {}\n",
        'app/Models/Post.php' => "<?php\n\nnamespace App\\Models;\n\nclass Post {}\n",
        'app/Http/Controllers/Admin/HandlesPosts.php' => "<?php\n\nnamespace App\\Http\\Controllers\\Admin;\n\ntrait HandlesPosts {}\n",
        'routes/web.php' => "<?php\n",
        'routes/api.php' => "<?php\n",
        'routes/README.md' => "Routes.\n",
    ]);
    symlink("{$outside}/stolen.php", "{$root}/routes/stolen.php");

    try {
        $project = services()->projectLoader()->load($root);
        $diagnostics = new Diagnostics();
        $classes = services()->classIndexer()->index($project, $diagnostics->scope('classes'));

        expect(services()->codeFiles()->of($project, $classes, $diagnostics->scope('resources')))->toBe([
            'app/Http/Controllers/Admin/HandlesPosts.php',
            'app/Http/Controllers/PostController.php',
            'app/Models/Post.php',
            'routes/api.php',
            'routes/web.php',
        ])->and(describeDiagnostics($diagnostics->all()))->toBe(['resources: routes/stolen.php links to a file outside the project and is not read.']);
    } finally {
        removeDirectory($root);
        removeDirectory($outside);
    }
});
