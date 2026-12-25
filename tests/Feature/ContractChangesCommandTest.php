<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Nexus\Project\Project;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A repository of the library fixture with a LegacyResource besides, committed on main.
 */
function libraryWithLegacy(string $repository): void
{
    copyDirectory(fixturePath('library'), $repository);
    writeFiles($repository, ['app/Http/Resources/LegacyResource.php' => <<<'PHP'
        <?php

        namespace App\Http\Resources;

        use Illuminate\Http\Request;
        use Illuminate\Http\Resources\Json\JsonResource;

        class LegacyResource extends JsonResource
        {
            public function toArray(Request $request): array
            {
                return ['id' => $this->id];
            }
        }
        PHP]);
    runGit($repository, 'init', '-q', '-b', 'main');
    runGit($repository, 'add', '.');
    runGit($repository, 'commit', '-q', '-m', 'Start');
}

/**
 * Changes the source of the fields of AuthorResource in the work tree.
 *
 * @param array<string, string> $replacements each text of the resource by the text it
 *                                            becomes
 */
function changeAuthorFields(string $repository, array $replacements): void
{
    $file = "{$repository}/app/Http/Resources/AuthorResource.php";
    file_put_contents($file, strtr((string) file_get_contents($file), $replacements));
}

/**
 * Takes LegacyResource away, and in AuthorResource takes website away, lets id be missing
 * and adds bio.
 */
function breakTheContract(string $repository): void
{
    unlink("{$repository}/app/Http/Resources/LegacyResource.php");
    changeAuthorFields($repository, [
        "            'website' => \$this->website,\n" => '',
        "'id' => \$this->id," => "'id' => \$this->when(\$this->id > 0, \$this->id),",
        "'joined_at' => \$this->joined_at," => "'joined_at' => \$this->joined_at,\n            'bio' => 'Writer',",
    ]);
}

/**
 * @param array<string, mixed> $input
 */
function runContractChanges(string $repository, array $input = []): CommandTester
{
    $tester = new CommandTester(new Application()->find('contract:changes'));
    $tester->execute(['path' => $repository, '--base' => 'main', ...$input], ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

beforeEach(function (): void {
    $this->repository = temporaryDirectory();
    libraryWithLegacy($this->repository);
});

afterEach(function (): void {
    removeDirectory($this->repository);
});

it('lists the changes since the base by resource, and fails where one breaks a client', function (): void {
    breakTheContract($this->repository);
    $commit = trim(gitOutput($this->repository, 'rev-parse', 'main'));

    $tester = runContractChanges($this->repository);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getErrorOutput())->toBe('')
        ->and(flatten($tester->getDisplay()))
        ->toContain('Base main, at commit ' . substr($commit, 0, 12))
        ->toContain('App\Http\Resources\AuthorResource --------------------------------- --------- ---------------- -------- --------- --------- '
            . 'Field Change Breaks Before After --------- ---------------- -------- --------- --------- '
            . 'id may be missing yes integer integer website removed yes unknown bio added no string')
        ->toContain('App\Http\Resources\LegacyResource --------------------------------- App\Http\Resources\LegacyResource is gone since main: a client of it breaks.')
        ->toContain('[ERROR] 4 changes to the JSON of 2 API resources since main; 3 break a client of the contract there.')
        ->and($this->repository . '/' . Project::NEXUS_DIRECTORY)->not->toBeDirectory();
});

it('passes where no change breaks a client', function (): void {
    changeAuthorFields($this->repository, ["'joined_at' => \$this->joined_at," => "'joined_at' => \$this->joined_at,\n            'bio' => 'Writer',"]);

    $tester = runContractChanges($this->repository);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))
        ->toContain('bio added no string')
        ->toContain('[OK] 1 change to the JSON of 1 API resource since main; none breaks a client of the contract there.');
});

it('says so where the JSON is the same as at the base', function (): void {
    $tester = runContractChanges($this->repository);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))->toContain('[OK] The JSON of the API resources is the same as at main.');
});

it('prints the changes as JSON', function (): void {
    breakTheContract($this->repository);

    $tester = runContractChanges($this->repository, ['--format' => 'json']);
    $report = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($report['base'])->toBe(['revision' => 'main', 'commit' => trim(gitOutput($this->repository, 'rev-parse', 'main'))])
        ->and($report['changes'])->toBe([
            ['resource' => 'App\Http\Resources\AuthorResource', 'field' => 'id', 'change' => 'field-optional', 'breaks' => true, 'before' => 'integer', 'after' => 'integer', 'location' => 'app/Http/Resources/AuthorResource.php:16'],
            ['resource' => 'App\Http\Resources\AuthorResource', 'field' => 'website', 'change' => 'field-removed', 'breaks' => true, 'before' => 'unknown', 'after' => null, 'location' => 'app/Http/Resources/AuthorResource.php:19'],
            ['resource' => 'App\Http\Resources\AuthorResource', 'field' => 'bio', 'change' => 'field-added', 'breaks' => false, 'before' => null, 'after' => 'string', 'location' => 'app/Http/Resources/AuthorResource.php:19'],
            ['resource' => 'App\Http\Resources\LegacyResource', 'field' => null, 'change' => 'resource-removed', 'breaks' => true, 'before' => '{id: unknown}', 'after' => null, 'location' => null],
        ])
        ->and($report['breaking'])->toBe(3)
        ->and($report['diagnostics'])->toBe([])
        ->and(array_map(static fn(array $diagnostic): array => [$diagnostic['severity'], $diagnostic['location']], $report['base_diagnostics']))
        ->toBe([['notice', 'app/Http/Resources/LegacyResource.php:8']]);
});

it('prints the changes as GitHub annotations, a gone field without a line of the code as it is', function (): void {
    breakTheContract($this->repository);
    $file = realpath($this->repository) . '/app/Http/Resources/AuthorResource.php';

    $tester = runContractChanges($this->repository, ['--format' => 'github']);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(explode("\n", rtrim($tester->getDisplay(), "\n")))->toBe([
            "::error file={$file},line=16,title=App\\Http\\Resources\\AuthorResource id%3A may be missing::id of App\\Http\\Resources\\AuthorResource may be missing, where at main it was always there: a client that reads it breaks.",
            '::error title=App\Http\Resources\AuthorResource website%3A removed::website of App\Http\Resources\AuthorResource, given at main in app/Http/Resources/AuthorResource.php:19, is gone: a client that reads it breaks.',
            "::notice file={$file},line=19,title=App\\Http\\Resources\\AuthorResource bio%3A added::bio of App\\Http\\Resources\\AuthorResource is new since main: string.",
            '::error title=App\Http\Resources\LegacyResource%3A resource removed::App\Http\Resources\LegacyResource is gone since main: a client of it breaks.',
            '4 changes to the JSON of 2 API resources since main; 3 break a client of the contract there.',
        ]);
});

it('reports a base revision git does not know', function (): void {
    $tester = runContractChanges($this->repository, ['--base' => 'nowhere']);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(flatten($tester->getErrorOutput()))->toContain('[ERROR] The contract at nowhere cannot be read: git merge-base exited with code 128: fatal:');
});

it('asks for the base revision', function (array $input): void {
    $tester = new CommandTester(new Application()->find('contract:changes'));
    $tester->execute(['path' => $this->repository, ...$input], ['capture_stderr_separately' => true]);

    expect($tester->getStatusCode())->toBe(Command::INVALID)
        ->and(flatten($tester->getErrorOutput()))->toContain('Name the revision to compare the contract with in --base, for example --base=main.');
})->with([
    'none given' => [[]],
    'an empty one' => [['--base' => '']],
]);

it('refuses a format it does not have', function (): void {
    $tester = runContractChanges($this->repository, ['--format' => 'openapi']);

    expect($tester->getStatusCode())->toBe(Command::INVALID)
        ->and(flatten($tester->getErrorOutput()))->toContain('The --format option must be "text" or "json" or "github".');
});

it('refuses a directory that is not a Laravel project', function (): void {
    $tester = runContractChanges($this->repository . '/app');

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('is not a Laravel project');
});
