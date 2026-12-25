<?php

declare(strict_types=1);

/**
 * The files of the archive GitHub makes of a commit, which Composer installs as the package
 * and a workflow runs as an action.
 *
 * @return list<string>
 */
function archivedFiles(): array
{
    $archive = tempnam(sys_get_temp_dir(), 'nexus') . '.tar';

    try {
        runGit(dirname(__DIR__, 2), 'archive', '--worktree-attributes', "--output={$archive}", 'HEAD');
        $root = "phar://{$archive}/";

        return array_map(
            static fn(SplFileInfo $file): string => substr($file->getPathname(), strlen($root)),
            array_values(iterator_to_array(new RecursiveIteratorIterator(new PharData($archive)), false)),
        );
    } finally {
        unlink($archive);
        unlink(substr($archive, 0, -strlen('.tar')));
    }
}

it('archives every action the README tells a workflow to use, with what it installs and runs', function (): void {
    preg_match_all('~uses: armdevstack/nexus(/[a-z]+)?@~', (string) file_get_contents(dirname(__DIR__, 2) . '/README.md'), $uses);
    $actions = array_map(static fn(string $path): string => ltrim("{$path}/action.yml", '/'), array_values(array_unique($uses[1])));

    expect($actions)->toEqualCanonicalizing(['action.yml', 'check/action.yml', 'contract/action.yml'])
        ->and(archivedFiles())->toContain('bin/nexus', 'composer.json', 'composer.lock', 'src/Services.php', ...$actions);
});

it('leaves what only a contributor needs out of the archive', function (): void {
    $directories = array_unique(array_map(static fn(string $file): string => explode('/', $file)[0], archivedFiles()));

    expect($directories)->not->toContain('tests')->not->toContain('benchmark')->not->toContain('.github');
});
