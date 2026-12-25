<?php

declare(strict_types=1);

use Nexus\Impact\Diff\FileChange;
use Nexus\Impact\Diff\Hunk;
use Nexus\Impact\Diff\UnifiedDiff;

/**
 * @return list<string>
 */
function describeChanges(string $diff): array
{
    return array_map(
        static fn(FileChange $change): string => sprintf(
            '%s %s%s lines [%s] removed after [%s]',
            $change->status->value,
            $change->oldPath === null ? '' : "{$change->oldPath} -> ",
            $change->path,
            implode(',', array_merge(...array_map(static fn(Hunk $hunk): array => $hunk->lines(), $change->hunks))),
            implode(',', array_map(static fn(Hunk $hunk): int => $hunk->start, array_filter($change->hunks, static fn(Hunk $hunk): bool => $hunk->count === 0))),
        ),
        new UnifiedDiff()->parse($diff),
    );
}

it('reads the changed lines of each file from the hunk headers', function (): void {
    $diff = <<<'DIFF'
        diff --git a/app/Post.php b/app/Post.php
        index 1111111..2222222 100644
        --- a/app/Post.php
        +++ b/app/Post.php
        @@ -3 +3 @@
        -class Post
        +final class Post
        @@ -10,2 +9,0 @@ final class Post
        -    public $old;
        -    public $older;
        @@ -20,0 +18,3 @@ final class Post
        +    public function a() {}
        +    public function b() {}
        +    public function c() {}
        diff --git a/app/New.php b/app/New.php
        new file mode 100644
        index 0000000..3333333
        --- /dev/null
        +++ b/app/New.php
        @@ -0,0 +1,2 @@
        +<?php
        +class Fresh {}
        diff --git a/app/Gone.php b/app/Gone.php
        deleted file mode 100644
        index 4444444..0000000
        --- a/app/Gone.php
        +++ /dev/null
        @@ -1 +0,0 @@
        -<?php
        DIFF;

    expect(describeChanges($diff))->toBe([
        'modified app/Post.php lines [3,18,19,20] removed after [9]',
        'added app/New.php lines [1,2] removed after []',
        'deleted app/Gone.php lines [] removed after [0]',
    ]);
});

it('reads renames, quoted paths and mode changes', function (): void {
    $diff = <<<'DIFF'
        diff --git a/app/Old.php b/app/Renamed.php
        similarity index 100%
        rename from app/Old.php
        rename to app/Renamed.php
        diff --git "a/app/Tab\there.php" "b/app/Tab\there.php"
        index 5555555..6666666 100644
        --- "a/app/Tab\there.php"
        +++ "b/app/Tab\there.php"
        @@ -1 +1 @@
        -<?php
        +<?php declare(strict_types=1);
        diff --git a/artisan b/artisan
        old mode 100644
        new mode 100755
        DIFF;

    expect(describeChanges($diff))->toBe([
        'renamed app/Old.php -> app/Renamed.php lines [] removed after []',
        "modified app/Tab\there.php lines [1] removed after []",
        'modified artisan lines [] removed after []',
    ]);
});

it('never takes file content for a header', function (): void {
    $diff = implode("\n", [
        'diff --git a/notes.txt b/notes.txt',
        '--- a/notes.txt',
        '+++ b/notes.txt',
        '@@ -1,2 +1,2 @@',
        '--- a/fake.php',
        '-diff --git a/fake.php b/fake.php',
        '+++ b/fake.php',
        '\ No newline at end of file',
        '+@@ -1 +1 @@',
        '\ No newline at end of file',
        '',
    ]);

    expect(describeChanges($diff))->toBe(['modified notes.txt lines [1,2] removed after []']);
});

it('keeps the lines each hunk replaced, without their markers', function (): void {
    $diff = implode("\n", [
        'diff --git a/app/Post.php b/app/Post.php',
        '--- a/app/Post.php',
        '+++ b/app/Post.php',
        '@@ -3,2 +3 @@',
        '-// old note',
        '-$a = 1;',
        '+$a = 2;',
        '@@ -9 +7,0 @@',
        '-    ',
        '\\ No newline at end of file',
        '@@ -12,0 +11 @@',
        '+$b = 3;',
        '',
    ]);

    expect(array_map(
        static fn(Hunk $hunk): array => [$hunk->start, $hunk->count, $hunk->replaced],
        new UnifiedDiff()->parse($diff)[0]->hunks,
    ))->toBe([
        [3, 1, ['// old note', '$a = 1;']],
        [7, 0, ['    ']],
        [11, 1, []],
    ]);
});

it('keeps the carriage return of each line, so a file that left CRLF rebuilds as it was', function (): void {
    $diff = implode("\n", [
        'diff --git a/app/Mail.php b/app/Mail.php',
        '--- a/app/Mail.php',
        '+++ b/app/Mail.php',
        '@@ -1,2 +1,2 @@',
        "-<?php\r",
        "-return 'Line one\r",
        '+<?php',
        "+return 'Line one",
        '',
    ]);
    $change = new UnifiedDiff()->parse($diff)[0];

    expect($change->path)->toBe('app/Mail.php')
        ->and($change->undo("<?php\nreturn 'Line one\nLine two';\n"))->toBe("<?php\r\nreturn 'Line one\r\nLine two';\n");
});

it('marks a file git compares as binary, also under a quoted path', function (): void {
    $diff = implode("\n", [
        'diff --git "a/app/Say \"Hi\".php" "b/app/Say \"Hi\".php"',
        'new file mode 100644',
        'index 0000000..1111111',
        'Binary files /dev/null and "b/app/Say \"Hi\".php" differ',
        'diff --git a/app/Post.php b/app/Post.php',
        '--- a/app/Post.php',
        '+++ b/app/Post.php',
        '@@ -3 +3 @@',
        '-class Post',
        '+final class Post',
        '',
    ]);

    expect(array_map(
        static fn(FileChange $change): string => "{$change->status->value} {$change->path}" . ($change->binary ? ' binary' : ''),
        new UnifiedDiff()->parse($diff),
    ))->toBe(['added app/Say "Hi".php binary', 'modified app/Post.php']);
});
