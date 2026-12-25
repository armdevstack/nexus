<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @param array<string, string|bool> $input
 */
function check(array $input): CommandTester
{
    $tester = new CommandTester(new Application()->find('check'));
    $tester->execute($input, ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

it('lists the findings of each check and the columns it could not check, and exits with 1', function (): void {
    $tester = check(['path' => fixturePath('library')]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getDisplay()))
        ->toContain('dropped-column-default ---------------------- '
            . 'app/Models/Author.php:21 authors.bio is renamed to biography, but App\Models\Author gives bio a default in $attributes: '
            . 'every new model starts with it, and saving one then fails on the missing column. '
            . 'Because of database/migrations/2025_04_01_000000_rename_bio_to_biography.php:12')
        ->toContain('dropped-column-resource ----------------------- '
            . 'app/Http/Resources/AuthorResource.php:18 authors.joined_at is renamed to registered_at, but App\Http\Resources\AuthorResource reads joined_at '
            . 'from App\Models\Author: the attribute is always null, or throws a MissingAttributeException where Model::preventAccessingMissingAttributes() is on, so the field built from it is null or left out of every response. '
            . 'Because of database/migrations/2025_05_01_000000_rename_joined_at_to_registered_at.php:12')
        ->toContain('dropped-column-fillable ----------------------- '
            . 'app/Models/Author.php:19 authors.bio is renamed to biography, but App\Models\Author lists bio as fillable: '
            . 'create(), update() and fill() set it from their input, and saving the model then fails on the missing column. '
            . 'Because of database/migrations/2025_04_01_000000_rename_bio_to_biography.php:12')
        ->toContain('missing-timestamp-column ------------------------ '
            . 'app/Models/Genre.php:7 genres has no column updated_at, but App\Models\Genre uses timestamps: '
            . 'Eloquent sets updated_at on every insert and update, which fails on the missing column. '
            . 'Because of database/migrations/2025_06_01_000000_create_genres_table.php:11')
        ->toContain('nullable-column-accessor ------------------------ '
            . 'app/Models/Book.php:25 books.isbn is nullable, but the accessor App\Models\Book::isbn() takes it as string: '
            . 'reading the attribute where the column is NULL throws a TypeError. '
            . 'Because of database/migrations/2025_02_01_000000_make_isbn_optional.php:12 '
            . 'app/Models/Concerns/HasPublicationDate.php:12 books.published_on is nullable, but the accessor '
            . 'App\Models\Concerns\HasPublicationDate::publishedOn() takes it as string: '
            . 'reading the attribute where the column is NULL throws a TypeError. '
            . 'Because of database/migrations/2025_01_02_000000_create_books_table.php:17')
        ->toContain('nullable-column-property ------------------------ '
            . 'app/Http/Resources/AuthorResource.php:9 authors.website is nullable, but App\Http\Resources\AuthorResource declares @property string $website '
            . 'for what it reads from App\Models\Author: PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. '
            . 'Because of database/migrations/2025_03_01_000000_add_website_to_authors.php:12 '
            . 'app/Models/Author.php:13 authors.website is nullable, but App\Models\Author declares @property string $website: '
            . 'PHPStan and IDEs take the attribute for never null and miss the code that breaks on NULL. '
            . 'Because of database/migrations/2025_03_01_000000_add_website_to_authors.php:12')
        ->toContain('renamed-column-cast ------------------- '
            . 'app/Models/Author.php:23 authors.joined_at is renamed to registered_at, but App\Models\Author still casts joined_at, and registered_at has no cast: '
            . 'Eloquent reads registered_at as the database returns it, without the cast datetime. '
            . 'Because of database/migrations/2025_05_01_000000_rename_joined_at_to_registered_at.php:12')
        ->toContain('Not checked ----------- * nullable-column-accessor app/Models/Book.php:30 books.subtitle is not checked. '
            . 'Nexus cannot read what the accessor App\Models\Book::subtitle() takes')
        ->toMatch('/\[ERROR\] 9 findings in 3 models and 1 API resource\. Checked in \d+\.\d\d s\./')
        ->and($tester->getErrorOutput())->toBe('');
});

it('writes the findings and the diagnostics as JSON, the same on every run', function (): void {
    $first = check(['path' => fixturePath('library'), '--format' => 'json']);
    $second = check(['path' => fixturePath('library'), '--format' => 'json']);
    $report = json_decode($first->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($first->getStatusCode())->toBe(Command::FAILURE)
        ->and($first->getDisplay())->toBe($second->getDisplay())
        ->and($report['summary'])->toBe(['models' => 3, 'resources' => 1, 'findings' => 9, 'accepted' => 0])
        ->and($report['resolved'])->toBe([])
        ->and($report['findings'][6])->toBe([
            'check' => 'nullable-column-accessor',
            'subject' => 'books.isbn App\Models\Book::isbn()',
            'location' => 'app/Models/Book.php:25',
            'evidence' => 'database/migrations/2025_02_01_000000_make_isbn_optional.php:12',
            'message' => 'books.isbn is nullable, but the accessor App\Models\Book::isbn() takes it as string: reading the attribute where the column is NULL throws a TypeError.',
        ])
        ->and(array_column($report['findings'], 'location'))->toBe(['app/Http/Resources/AuthorResource.php:9', 'app/Http/Resources/AuthorResource.php:18', 'app/Models/Author.php:13', 'app/Models/Author.php:19', 'app/Models/Author.php:21', 'app/Models/Author.php:23', 'app/Models/Book.php:25', 'app/Models/Concerns/HasPublicationDate.php:12', 'app/Models/Genre.php:7'])
        ->and(array_column($report['findings'], 'check'))->toBe(['nullable-column-property', 'dropped-column-resource', 'nullable-column-property', 'dropped-column-fillable', 'dropped-column-default', 'renamed-column-cast', 'nullable-column-accessor', 'nullable-column-accessor', 'missing-timestamp-column'])
        ->and(array_map(static fn(array $diagnostic): string => "{$diagnostic['severity']} {$diagnostic['source']} {$diagnostic['location']}", $report['diagnostics']))
        ->toBe(['notice nullable-column-accessor app/Models/Book.php:30']);
});

it('never runs project code', function (): void {
    $project = temporaryDirectory();
    copyDirectory(fixturePath('library'), $project);

    try {
        check(['path' => $project]);

        expect("{$project}/artisan-ran")->not->toBeFile()
            ->and("{$project}/.nexus")->not->toBeDirectory();
    } finally {
        removeDirectory($project);
    }
});

it('exits with 0 when every accessor takes what its column holds', function (): void {
    $project = temporaryProject([
        'database/migrations/2025_01_01_000000_create_books_table.php' => "<?php\n\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\n"
            . "return new class {\n    public function up(): void\n    {\n        Schema::create('books', function (Blueprint \$table) {\n"
            . "            \$table->id();\n            \$table->string('isbn')->nullable();\n            \$table->timestamps();\n        });\n    }\n};\n",
        ...modelFiles(['Book' => "class Book extends Model\n{\n    protected function isbn(): Attribute\n    {\n        return Attribute::make(get: fn (?string \$value) => \$value);\n    }\n}"]),
    ]);

    try {
        $tester = check(['path' => $project]);

        expect($tester->getStatusCode())->toBe(Command::SUCCESS)
            ->and(flatten($tester->getDisplay()))->toMatch('/\[OK\] No findings in 1 model\. Checked in \d+\.\d\d s\./')
            ->not->toContain('Not checked');
    } finally {
        removeDirectory($project);
    }
});

it('lists what the analysis could not read and the check that could not check each column, each on one line', function (): void {
    $project = temporaryProject([
        'database/migrations/2025_01_01_000000_create_posts_table.php' => "<?php\n\nuse Illuminate\\Database\\Schema\\Blueprint;\nuse Illuminate\\Support\\Facades\\Schema;\n\n"
            . "return new class {\n    public function up(): void\n    {\n        Schema::create('posts', function (Blueprint \$table) {\n"
            . "            \$table->id();\n            \$table->string('title')->nullable();\n            \$table->timestamps();\n        });\n    }\n};\n",
        ...modelFiles([
            'Post' => "/**\n * @property string \$title\n */\nclass Post extends Model\n{\n    protected \$casts = ['title' => \"money\\n [OK] No findings in 1 model.\"];\n}",
            'Draft' => 'class Draft extends Model {',
        ]),
    ]);

    try {
        $tester = check(['path' => $project]);
        $display = $tester->getDisplay();

        expect($tester->getStatusCode())->toBe(Command::SUCCESS)
            ->and(flatten($display))->toContain(
                'Not checked ----------- * nullable-column-property app/Models/Post.php:11 posts.title is not checked. '
                . "Nexus does not know the cast money\u{2424} [OK] No findings in 1 model.",
            )
            ->toContain('Not read -------- * classes app/Models/Draft.php:11 PHP syntax error: Syntax error, unexpected EOF')
            ->and(preg_match_all('/^ \[OK\]/m', $display))->toBe(1);
    } finally {
        removeDirectory($project);
    }
});

it('refuses a directory that is not a Laravel project', function (): void {
    $tester = check(['path' => fixturePath('not-laravel')]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(flatten($tester->getErrorOutput()))->toContain('[ERROR]');
});

it('refuses an unknown format', function (): void {
    $tester = check(['path' => fixturePath('library'), '--format' => 'xml']);

    expect($tester->getStatusCode())->toBe(Command::INVALID)
        ->and(flatten($tester->getErrorOutput()))->toContain('The --format option must be "text" or "json" or "github".');
});

/**
 * Runs the test on a copy of the library fixture, which the baseline is written into.
 *
 * @param Closure(string): void $test given the root of the copy
 */
function withLibraryCopy(Closure $test): void
{
    $project = temporaryDirectory();
    copyDirectory(fixturePath('library'), $project);

    try {
        $test($project);
    } finally {
        removeDirectory($project);
    }
}

it('writes every finding to the baseline in the project and prints nothing else', function (): void {
    withLibraryCopy(function (string $project): void {
        $tester = check(['path' => $project, '--generate-baseline' => true]);
        $baseline = json_decode((string) file_get_contents("{$project}/nexus-baseline.json"), true, flags: JSON_THROW_ON_ERROR);

        expect($tester->getStatusCode())->toBe(Command::SUCCESS)
            ->and(trim(flatten($tester->getDisplay())))->toBe('[OK] Wrote 9 findings to nexus-baseline.json: check reports only the findings it does not hold.')
            ->and($tester->getErrorOutput())->toBe('')
            ->and($baseline['version'])->toBe(1)
            ->and(array_sum(array_column($baseline['findings'], 'count')))->toBe(9)
            ->and($baseline['findings'][0])->toBe([
                'check' => 'dropped-column-resource',
                'file' => 'app/Http/Resources/AuthorResource.php',
                'subject' => 'authors.joined_at App\Http\Resources\AuthorResource joined_at App\Models\Author',
                'count' => 1,
            ]);
    });
});

it('accepts the findings of the baseline after the code around them moves, and exits with 0', function (): void {
    withLibraryCopy(function (string $project): void {
        check(['path' => $project, '--generate-baseline' => true]);

        foreach (['app/Models/Author.php', 'app/Models/Book.php'] as $file) {
            file_put_contents("{$project}/{$file}", preg_replace('/^<\?php\n/', "<?php\n\n// Moved down.\n", (string) file_get_contents("{$project}/{$file}")));
        }

        $tester = check(['path' => $project]);

        expect($tester->getStatusCode())->toBe(Command::SUCCESS)
            ->and(flatten($tester->getDisplay()))
            ->toMatch('/\[OK\] No findings in 3 models and 1 API resource besides the 9 the baseline accepts\. Checked in \d+\.\d\d s\./')
            ->not->toContain('nullable-column-accessor ---')
            ->not->toContain('Resolved since the baseline');
    });
});

it('reports the findings the baseline does not hold, and exits with 1', function (): void {
    withLibraryCopy(function (string $project): void {
        check(['path' => $project, '--generate-baseline' => true]);
        $baseline = json_decode((string) file_get_contents("{$project}/nexus-baseline.json"), true, flags: JSON_THROW_ON_ERROR);
        $baseline['findings'] = array_values(array_filter($baseline['findings'], static fn(array $entry): bool => $entry['check'] !== 'missing-timestamp-column'));
        file_put_contents("{$project}/nexus-baseline.json", json_encode($baseline, JSON_THROW_ON_ERROR));

        $tester = check(['path' => $project]);

        expect($tester->getStatusCode())->toBe(Command::FAILURE)
            ->and(flatten($tester->getDisplay()))
            ->toContain('missing-timestamp-column ------------------------ app/Models/Genre.php:7 genres has no column updated_at')
            ->not->toContain('nullable-column-accessor ---')
            ->toMatch('/\[ERROR\] 1 finding in 3 models and 1 API resource besides the 8 the baseline accepts\. Checked in \d+\.\d\d s\./');
    });
});

it('lists the findings of the baseline no longer found, without failing on them', function (): void {
    withLibraryCopy(function (string $project): void {
        check(['path' => $project, '--generate-baseline' => true]);
        $baseline = json_decode((string) file_get_contents("{$project}/nexus-baseline.json"), true, flags: JSON_THROW_ON_ERROR);
        $baseline['findings'][] = ['check' => 'nullable-column-accessor', 'file' => 'app/Models/Book.php', 'subject' => 'books.title App\Models\Book::title()', 'count' => 2];
        file_put_contents("{$project}/nexus-baseline.json", json_encode($baseline, JSON_THROW_ON_ERROR));

        $text = check(['path' => $project]);
        $json = check(['path' => $project, '--format' => 'json']);
        $report = json_decode($json->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

        expect($text->getStatusCode())->toBe(Command::SUCCESS)
            ->and(flatten($text->getDisplay()))->toContain(
                'Resolved since the baseline --------------------------- '
                . '* nullable-column-accessor app/Models/Book.php books.title App\Models\Book::title() (2 times) '
                . 'The baseline still accepts them: generate it again with --generate-baseline to take them out.',
            )
            ->and($json->getStatusCode())->toBe(Command::SUCCESS)
            ->and($report['summary'])->toBe(['models' => 3, 'resources' => 1, 'findings' => 0, 'accepted' => 9])
            ->and($report['findings'])->toBe([])
            ->and($report['resolved'])->toBe([['check' => 'nullable-column-accessor', 'file' => 'app/Models/Book.php', 'subject' => 'books.title App\Models\Book::title()', 'count' => 2]]);
    });
});

it('writes and reads the baseline --baseline names', function (): void {
    withLibraryCopy(function (string $project): void {
        $file = "{$project}/config/nexus/baseline.json";
        mkdir(dirname($file), recursive: true);

        $generated = check(['path' => $project, '--baseline' => $file, '--generate-baseline' => true]);
        $checked = check(['path' => $project, '--baseline' => $file]);

        expect($generated->getStatusCode())->toBe(Command::SUCCESS)
            ->and(flatten($generated->getDisplay()))->toContain('[OK] Wrote 9 findings to ')
            ->and($file)->toBeFile()
            ->and("{$project}/nexus-baseline.json")->not->toBeFile()
            ->and($checked->getStatusCode())->toBe(Command::SUCCESS)
            ->and(flatten($checked->getDisplay()))->toContain('besides the 9 the baseline accepts');
    });
});

it('refuses a baseline --baseline names that does not exist', function (): void {
    $tester = check(['path' => fixturePath('library'), '--baseline' => '/nonexistent/baseline.json']);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(trim(flatten($tester->getErrorOutput())))->toBe('[ERROR] Cannot read the baseline /nonexistent/baseline.json: there is no such file.');
});

it('refuses a baseline in the project it cannot use, rather than report every finding, until it is generated again', function (): void {
    withLibraryCopy(function (string $project): void {
        file_put_contents("{$project}/nexus-baseline.json", '{"version": 2, "findings": []}');

        $tester = check(['path' => $project]);

        expect($tester->getStatusCode())->toBe(Command::FAILURE)
            ->and($tester->getDisplay())->toBe('')
            ->and(flatten($tester->getErrorOutput()))->toContain('[ERROR] The baseline ')->toContain('is not one Nexus can use: its version is not 1.')
            ->and(check(['path' => $project, '--generate-baseline' => true])->getStatusCode())->toBe(Command::SUCCESS)
            ->and(check(['path' => $project])->getStatusCode())->toBe(Command::SUCCESS);
    });
});

it('skips the checks and leaves out the paths the settings of the project name', function (): void {
    withLibraryCopy(function (string $project): void {
        file_put_contents("{$project}/nexus.json", json_encode(['check' => ['skip-checks' => ['nullable-column-accessor'], 'skip-paths' => ['app/Http']]], JSON_THROW_ON_ERROR));

        $tester = check(['path' => $project]);
        $display = flatten($tester->getDisplay());

        expect($tester->getStatusCode())->toBe(Command::FAILURE)
            ->and($display)->not->toContain('nullable-column-accessor')
            ->not->toContain('AuthorResource.php')
            ->toContain('app/Models/Author.php:13 authors.website is nullable')
            ->toMatch('/\[ERROR\] 5 findings in 3 models and 1 API resource\. Checked in \d+\.\d\d s\./');
    });
});

it('writes and reads the baseline the settings name, unless --baseline names another', function (): void {
    withLibraryCopy(function (string $project): void {
        mkdir("{$project}/build");
        file_put_contents("{$project}/nexus.json", '{"check": {"baseline": "build/nexus-baseline.json"}}');

        $missing = check(['path' => $project]);
        $generated = check(['path' => $project, '--generate-baseline' => true]);
        $checked = check(['path' => $project]);
        $overridden = check(['path' => $project, '--baseline' => "{$project}/other-baseline.json"]);

        expect($missing->getStatusCode())->toBe(Command::FAILURE)
            ->and(flatten($missing->getErrorOutput()))->toContain('build/nexus-baseline.json: there is no such file.')
            ->and(trim(flatten($generated->getDisplay())))->toBe('[OK] Wrote 9 findings to build/nexus-baseline.json: check reports only the findings it does not hold.')
            ->and("{$project}/build/nexus-baseline.json")->toBeFile()
            ->and("{$project}/nexus-baseline.json")->not->toBeFile()
            ->and($checked->getStatusCode())->toBe(Command::SUCCESS)
            ->and(flatten($checked->getDisplay()))->toContain('besides the 9 the baseline accepts')
            ->and($overridden->getStatusCode())->toBe(Command::FAILURE)
            ->and(flatten($overridden->getErrorOutput()))->toContain('other-baseline.json: there is no such file.');
    });
});

it('refuses settings it cannot use before checking anything', function (): void {
    withLibraryCopy(function (string $project): void {
        file_put_contents("{$project}/nexus.json", '{"check": {"skip-checks": ["nullable-columns"]}}');

        $tester = check(['path' => $project]);

        expect($tester->getStatusCode())->toBe(Command::FAILURE)
            ->and($tester->getDisplay())->toBe('')
            ->and(flatten($tester->getErrorOutput()))->toContain('[ERROR] Cannot use the settings in ')
            ->toContain('check.skip-checks names no check "nullable-columns"; the checks are nullable-column-accessor,');
    });
});

it('fails on findings the baseline accepts that are gone when the settings ask for it', function (): void {
    withLibraryCopy(function (string $project): void {
        check(['path' => $project, '--generate-baseline' => true]);
        $baseline = json_decode((string) file_get_contents("{$project}/nexus-baseline.json"), true, flags: JSON_THROW_ON_ERROR);
        $baseline['findings'][] = ['check' => 'nullable-column-accessor', 'file' => 'app/Models/Book.php', 'subject' => 'books.title App\Models\Book::title()', 'count' => 2];
        file_put_contents("{$project}/nexus-baseline.json", json_encode($baseline, JSON_THROW_ON_ERROR));
        file_put_contents("{$project}/nexus.json", '{"check": {"fail-on-resolved": true}}');

        $stale = check(['path' => $project]);
        check(['path' => $project, '--generate-baseline' => true]);
        $current = check(['path' => $project]);

        expect($stale->getStatusCode())->toBe(Command::FAILURE)
            ->and(flatten($stale->getDisplay()))->toContain('Resolved since the baseline')
            ->toMatch('/\[ERROR\] No findings in 3 models and 1 API resource besides the 9 the baseline accepts\. The baseline accepts 2 findings no longer found: generate it again\. Checked in \d+\.\d\d s\./')
            ->and($current->getStatusCode())->toBe(Command::SUCCESS);
    });
});

it('writes each finding as a GitHub annotation on its line, named from the directory Nexus runs in, and exits with 1', function (): void {
    $tester = check(['path' => fixturePath('library'), '--format' => 'github']);
    $lines = explode("\n", rtrim($tester->getDisplay(), "\n"));

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($lines[0])->toStartWith('::error file=tests/Fixtures/library/app/Http/Resources/AuthorResource.php,line=9,title=nullable-column-property::authors.website is nullable')
        ->and(end($lines))->toMatch('/^9 findings in 3 models and 1 API resource\. Checked in \d+\.\d\d s\.$/')
        ->and($tester->getErrorOutput())->toBe('');
});
