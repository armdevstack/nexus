<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

beforeEach(function (): void {
    $this->directory = temporaryDirectory();
});

afterEach(function (): void {
    removeDirectory($this->directory);
});

/**
 * @param array<string, string> $input
 */
function analyze(array $input): CommandTester
{
    $tester = new CommandTester(new Application()->find('analyze'));
    $tester->execute($input, ['decorated' => false, 'capture_stderr_separately' => true]);

    return $tester;
}

it('prints a summary of the graph and writes the index', function (): void {
    $index = "{$this->directory}/index.sqlite";
    $tester = analyze(['path' => fixturePath('blog'), '--index' => $index]);
    $display = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($display)->toContain(
            'Nexus for Laravel ' . Application::VERSION,
            'Laravel 12.8.1',
            'Routes 8',
            'Actions 6',
            'Jobs 1',
            'Listeners 2',
            'Model uses 14',
            'Model writes 4',
            'Models 8',
            'Resources 3',
            'Resource models 2',
            'Tables 14',
            'Columns 73',
            'Foreign keys 9',
            'Migrations 12',
            'Diagnostics: 0 warnings, 11 notices',
        )
        ->and(is_file($index))->toBeTrue();
});

it('prints the whole graph as JSON', function (): void {
    $tester = analyze(['path' => fixturePath('blog'), '--index' => "{$this->directory}/index.sqlite", '--format' => 'json']);
    $report = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($report['summary'])->toBe([
            'routes' => 8,
            'actions' => 6,
            'jobs' => 1,
            'listeners' => 2,
            'model_uses' => 14,
            'model_writes' => 4,
            'models' => 8,
            'resources' => 3,
            'resource_models' => 2,
            'tables' => 14,
            'columns' => 73,
            'foreign_keys' => 9,
            'migrations' => 12,
        ])
        ->and($report['nodes'])->toHaveCount(130)
        ->and($report['diagnostics'])->toHaveCount(11);
});

it('produces the same JSON report on every run', function (): void {
    $run = fn(): string => analyze([
        'path' => fixturePath('blog'),
        '--index' => "{$this->directory}/index.sqlite",
        '--format' => 'json',
    ])->getDisplay();

    expect($run())->toBe($run());
});

it('keeps analyzing when artisan cannot boot the project', function (): void {
    $tester = analyze(['path' => fixturePath('broken'), '--index' => "{$this->directory}/index.sqlite"]);
    $display = (string) preg_replace('/\s+/', ' ', $tester->getDisplay());

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($display)->toContain('Diagnostics: 1 warning, 2 notices', 'warning routes', 'Connection refused');
});

it('explains why a directory is not a Laravel project', function (): void {
    $tester = analyze(['path' => fixturePath('not-laravel')]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('composer.json does not require laravel/framework');
});

it('rejects an unknown output format', function (): void {
    $tester = analyze(['path' => fixturePath('blog'), '--format' => 'xml']);

    expect($tester->getStatusCode())->toBe(Command::INVALID)
        ->and($tester->getErrorOutput())->toContain('must be "text" or "json"');
});

it('runs artisan with the PHP binary passed in --php', function (): void {
    $tester = analyze([
        'path' => fixturePath('blog'),
        '--index' => "{$this->directory}/index.sqlite",
        '--php' => PHP_BINARY,
    ]);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and((string) preg_replace('/\s+/', ' ', $tester->getDisplay()))->toContain('Routes 8');
});

it('explains a --php value that is not executable', function (): void {
    $tester = analyze(['path' => fixturePath('blog'), '--php' => '/nowhere/php']);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and(flatten($tester->getErrorOutput()))->toContain('/nowhere/php is not an executable PHP binary');
});

it('keeps standard output clean for JSON readers when it fails', function (): void {
    $tester = analyze(['path' => fixturePath('not-laravel'), '--format' => 'json']);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(flatten($tester->getErrorOutput()))->toContain('is not a Laravel project');
});

it('shows terminal control characters in errors instead of sending them to the terminal', function (): void {
    $tester = analyze(['path' => "/missing/\e[2Jproject"]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getErrorOutput())->not->toContain("\e")
        ->toContain("/missing/\u{241B}[2Jproject");
});

it('refuses to write the index through a .nexus link that leads elsewhere', function (): void {
    $project = temporaryProject();
    symlink($this->directory, "{$project}/.nexus");

    try {
        $tester = analyze(['path' => $project]);

        expect($tester->getStatusCode())->toBe(Command::FAILURE)
            ->and(flatten($tester->getErrorOutput()))->toContain('.nexus is a symbolic link')
            ->and(glob("{$this->directory}/*"))->toBe([]);
    } finally {
        removeDirectory($project);
    }
});

it('reads the source only with --static and never runs project code', function (): void {
    $project = temporaryProject([
        'artisan' => "<?php\n\nfile_put_contents(__DIR__ . '/artisan-ran', 'yes');\n",
        'app/Models/Order.php' => "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass Order extends Model {}\n",
    ]);

    try {
        $tester = analyze(['path' => $project, '--static' => true, '--index' => "{$this->directory}/index.sqlite", '--format' => 'json']);
        $report = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

        expect($tester->getStatusCode())->toBe(Command::SUCCESS)
            ->and(file_exists("{$project}/artisan-ran"))->toBeFalse()
            ->and($report['summary']['models'])->toBe(1)
            ->and($report['diagnostics'])->toContain([
                'severity' => 'notice',
                'source' => 'routes',
                'location' => null,
                'message' => 'Not collected: collecting routes runs project code, and this analysis reads the source only.',
            ]);
    } finally {
        removeDirectory($project);
    }
});
