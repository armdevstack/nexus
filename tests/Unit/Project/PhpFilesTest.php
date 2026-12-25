<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Project\PhpFiles;

it('leaves out the project\'s own vendor, node_modules and storage, and reads directories of those names deeper in', function (): void {
    $root = temporaryProject([
        'Invoice.php' => "<?php\n",
        'vendor/laravel/framework/Model.php' => "<?php\n",
        'node_modules/tool/build.php' => "<?php\n",
        'storage/framework/views/compiled.php' => "<?php\n",
        'resources/views/vendor/pagination/simple.blade.php' => "<nav></nav>\n",
        'resources/views/livewire/storage/index.blade.php' => "<div></div>\n",
        'app/Services/node_modules/Shim.php' => "<?php\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $files = new PhpFiles()->in($project, [$project->path()], new Diagnostics()->scope('classes'));

        expect(array_map($project->relativePath(...), $files))->toBe([
            'Invoice.php',
            'app/Services/node_modules/Shim.php',
            'resources/views/livewire/storage/index.blade.php',
            'resources/views/vendor/pagination/simple.blade.php',
        ]);
    } finally {
        removeDirectory($root);
    }
});
