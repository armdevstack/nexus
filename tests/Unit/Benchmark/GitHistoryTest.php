<?php

declare(strict_types=1);

use Nexus\Benchmark\ChangedFile;
use Nexus\Benchmark\GitHistory;
use Nexus\Project\BoundedCommand;

it('lists the commits that change PHP and have their parent, the first PHP one included', function (): void {
    $root = temporaryDirectory();

    try {
        $commit = static function (string $message, array $files) use ($root): string {
            writeFiles($root, $files);
            runGit($root, 'add', '.');
            runGit($root, 'commit', '-q', '-m', $message);

            return trim(gitOutput($root, 'rev-parse', 'HEAD'));
        };

        runGit($root, 'init', '-q', '-b', 'main');
        $commit('Start with a readme', ['README.md' => "# Blog\n"]);
        $firstClass = $commit('Add a class', ['app/Post.php' => "<?php\n"]);
        $commit('Reword the readme', ['README.md' => "# The blog\n"]);
        $filled = $commit('Fill the class', ['app/Post.php' => "<?php\n\nclass Post {}\n"]);

        expect(new GitHistory(new BoundedCommand(timeoutSeconds: 30.0), $root)->commits('HEAD', 10))
            ->toBe([$filled, $firstClass]);
    } finally {
        removeDirectory($root);
    }
});

it('leaves out the commits that change PHP only in the directories given', function (): void {
    $root = temporaryDirectory();

    try {
        runGit($root, 'init', '-q', '-b', 'main');
        writeFiles($root, ['app/Post.php' => "<?php\n", 'tests/PostTest.php' => "<?php\n"]);
        runGit($root, 'add', '.');
        runGit($root, 'commit', '-q', '-m', 'Start');
        writeFiles($root, ['app/Post.php' => "<?php\n\nclass Post {}\n", 'tests/PostTest.php' => "<?php\n\n// The post.\n"]);
        runGit($root, 'commit', '-q', '-am', 'Fill the class and its test');
        $both = trim(gitOutput($root, 'rev-parse', 'HEAD'));
        writeFiles($root, ['tests/PostTest.php' => "<?php\n\n// The post, filled.\n"]);
        runGit($root, 'commit', '-q', '-am', 'Reword the test');

        expect(new GitHistory(new BoundedCommand(timeoutSeconds: 30.0), $root)->commits('HEAD', 10, ['tests']))->toBe([$both]);
    } finally {
        removeDirectory($root);
    }
});

it('lists the changes under a path and the ignored files, puts files back as a commit holds them, and cleans the rest', function (): void {
    $root = temporaryDirectory();
    $history = new GitHistory(new BoundedCommand(timeoutSeconds: 30.0), $root);

    try {
        runGit($root, 'init', '-q', '-b', 'main');
        writeFiles($root, ['.gitignore' => ".env\nvendor/\n", 'app/Post.php' => "<?php\n", 'tests/PostTest.php' => "<?php\n", 'tests/OldTest.php' => "<?php\n"]);
        runGit($root, 'add', '.');
        runGit($root, 'commit', '-q', '-m', 'Start');
        $start = trim(gitOutput($root, 'rev-parse', 'HEAD'));
        writeFiles($root, ['app/Post.php' => "<?php\n\nclass Post {}\n", 'tests/PostTest.php' => "<?php\n\n// The post.\n", 'tests/NewTest.php' => "<?php\n"]);
        unlink("{$root}/tests/OldTest.php");
        runGit($root, 'add', '-A');
        runGit($root, 'commit', '-q', '-m', 'Change the post and its tests');
        writeFiles($root, ['.env' => "APP_KEY=base64:key\n", '.env.example' => "APP_KEY=\n", 'vendor/autoload.php' => "<?php\n", 'storage/run.log' => "ran\n"]);

        $changed = array_map(static fn(ChangedFile $file): string => "{$file->status} {$file->path}", $history->changedFiles('HEAD', ['tests']));
        $ignored = $history->ignored('.env*');
        $history->restore($root, $start, ['tests/OldTest.php', 'tests/PostTest.php']);
        $history->clean($root);

        expect($changed)->toBe(['A tests/NewTest.php', 'D tests/OldTest.php', 'M tests/PostTest.php'])
            ->and($ignored)->toBe(['.env'])
            ->and(file_get_contents("{$root}/tests/PostTest.php"))->toBe("<?php\n")
            ->and("{$root}/tests/OldTest.php")->toBeFile()
            ->and("{$root}/app/Post.php")->toBeFile()
            ->and("{$root}/tests/NewTest.php")->toBeFile()
            ->and("{$root}/storage")->not->toBeDirectory()
            ->and("{$root}/.env.example")->not->toBeFile()
            ->and("{$root}/vendor/autoload.php")->toBeFile()
            ->and("{$root}/.env")->toBeFile();
    } finally {
        removeDirectory($root);
    }
});
