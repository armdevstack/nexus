<?php

declare(strict_types=1);

use Nexus\Check\Baseline;
use Nexus\Check\BaselineEntry;
use Nexus\Check\BaselineFailed;

/**
 * Reads the JSON as a baseline file and gives the message it is refused with, or null.
 */
function baselineRefusal(string $json): ?string
{
    $directory = temporaryDirectory();
    file_put_contents("{$directory}/nexus-baseline.json", $json);

    try {
        services()->baselineFile()->read("{$directory}/nexus-baseline.json");
    } catch (BaselineFailed $exception) {
        return str_replace($directory, '<dir>', $exception->getMessage());
    } finally {
        removeDirectory($directory);
    }

    return null;
}

it('writes a baseline as JSON a project can commit and reads it back', function (): void {
    $directory = temporaryDirectory();
    $baseline = Baseline::withEntries([
        new BaselineEntry('nullable-column-property', 'app/Models/Post.php', 'posts.title App\Models\Post $title', 2),
        new BaselineEntry('dropped-column-fillable', 'app/Models/Author.php', 'authors.bio App\Models\Author bio'),
    ]);

    try {
        services()->baselineFile()->write("{$directory}/nexus-baseline.json", $baseline);

        expect(file_get_contents("{$directory}/nexus-baseline.json"))->toBe(<<<'JSON'
            {
                "version": 1,
                "findings": [
                    {
                        "check": "dropped-column-fillable",
                        "file": "app/Models/Author.php",
                        "subject": "authors.bio App\\Models\\Author bio",
                        "count": 1
                    },
                    {
                        "check": "nullable-column-property",
                        "file": "app/Models/Post.php",
                        "subject": "posts.title App\\Models\\Post $title",
                        "count": 2
                    }
                ]
            }

            JSON)
            ->and(services()->baselineFile()->read("{$directory}/nexus-baseline.json"))->toEqual($baseline)
            ->and(glob("{$directory}/.*.tmp"))->toBe([]);
    } finally {
        removeDirectory($directory);
    }
});

it('refuses a file that holds no baseline, and says why', function (string $json, string $reason): void {
    expect(baselineRefusal($json))->toBe("The baseline <dir>/nexus-baseline.json is not one Nexus can use: {$reason}.");
})->with([
    'a list' => ['[]', 'it holds no object with a version and findings, in that order'],
    'another key' => ['{"version": 1, "findings": [], "ignore": []}', 'it holds no object with a version and findings, in that order'],
    'another version' => ['{"version": 2, "findings": []}', 'its version is not 1'],
    'findings that are no list' => ['{"version": 1, "findings": {"a": 1}}', 'its findings are not a list'],
    'a finding without a count' => ['{"version": 1, "findings": [{"check": "a", "file": "b", "subject": "c"}]}', 'finding 1 does not hold a check, a file, a subject and a count, in that order'],
    'an empty subject' => ['{"version": 1, "findings": [{"check": "a", "file": "b", "subject": "", "count": 1}]}', 'the check, the file or the subject of finding 1 is not text, or is empty'],
    'a check that is no text' => ['{"version": 1, "findings": [{"check": 1, "file": "b", "subject": "c", "count": 1}]}', 'the check, the file or the subject of finding 1 is not text, or is empty'],
    'a count of zero' => ['{"version": 1, "findings": [{"check": "a", "file": "b", "subject": "c", "count": 0}]}', 'the count of finding 1 is not a whole number above zero'],
    'a count that is no number' => ['{"version": 1, "findings": [{"check": "a", "file": "b", "subject": "c", "count": "1"}]}', 'the count of finding 1 is not a whole number above zero'],
]);

it('refuses a file it cannot read as JSON, and says why', function (string $json, string $reason): void {
    expect(baselineRefusal($json))->toStartWith("Cannot read the baseline <dir>/nexus-baseline.json: {$reason}");
})->with([
    // PHP 8.6 adds where the JSON breaks, as "near location 1:15".
    'no JSON' => ['{"version": 1,', 'it is not valid JSON: syntax error'],
    'nesting deeper than the format' => ['{"version": 1, "findings": [{"check": ["a"], "file": "b", "subject": "c", "count": 1}]}', 'it nests deeper than its format.'],
]);

it('refuses a file larger than any baseline before reading it', function (): void {
    $directory = temporaryDirectory();
    $handle = fopen("{$directory}/nexus-baseline.json", 'w');
    expect($handle)->not->toBeFalse();
    // A sparse file: its size counts, without taking the space.
    ftruncate($handle, 64 * 1024 * 1024 + 1);
    fclose($handle);

    try {
        services()->baselineFile()->read("{$directory}/nexus-baseline.json");
    } catch (BaselineFailed $exception) {
        expect($exception->getMessage())->toEndWith('nexus-baseline.json: it is larger than 64 MiB.');

        return;
    } finally {
        removeDirectory($directory);
    }

    $this->fail('The baseline was read.');
});

it('says so when there is no file to read', function (): void {
    expect(static fn() => services()->baselineFile()->read('/nonexistent/nexus-baseline.json'))
        ->toThrow(BaselineFailed::class, 'Cannot read the baseline /nonexistent/nexus-baseline.json: there is no such file.');
});

it('reads only a regular file, since a pipe or a device could block or never end', function (): void {
    $directory = temporaryDirectory();
    mkdir("{$directory}/nexus-baseline.json");

    try {
        expect(static fn() => services()->baselineFile()->read("{$directory}/nexus-baseline.json"))
            ->toThrow(BaselineFailed::class, "Cannot read the baseline {$directory}/nexus-baseline.json: it is not a regular file.");
    } finally {
        removeDirectory($directory);
    }
});

it('replaces a symbolic link with the baseline and leaves what it points at alone', function (): void {
    $directory = temporaryDirectory();
    file_put_contents("{$directory}/elsewhere.json", 'untouched');
    symlink("{$directory}/elsewhere.json", "{$directory}/nexus-baseline.json");

    try {
        services()->baselineFile()->write("{$directory}/nexus-baseline.json", Baseline::of([]));

        expect(is_link("{$directory}/nexus-baseline.json"))->toBeFalse()
            ->and(file_get_contents("{$directory}/elsewhere.json"))->toBe('untouched')
            ->and(services()->baselineFile()->read("{$directory}/nexus-baseline.json")->entries)->toBe([]);
    } finally {
        removeDirectory($directory);
    }
});

it('says why it cannot write a baseline and leaves nothing behind', function (): void {
    $directory = temporaryDirectory();

    try {
        expect(static fn() => services()->baselineFile()->write("{$directory}/missing/nexus-baseline.json", Baseline::of([])))
            ->toThrow(BaselineFailed::class, "Cannot write the baseline {$directory}/missing/nexus-baseline.json: file_put_contents(")
            ->and(glob("{$directory}/*"))->toBe([]);
    } finally {
        removeDirectory($directory);
    }
});
