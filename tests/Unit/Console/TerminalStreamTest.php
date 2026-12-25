<?php

declare(strict_types=1);

use Nexus\Console\TerminalStream;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Sends the pieces through a stream and returns what it printed.
 */
function streamed(string ...$pieces): string
{
    $output = new BufferedOutput();
    $stream = new TerminalStream($output);

    foreach ($pieces as $piece) {
        $stream->write($piece);
    }

    $stream->finish();

    return $output->fetch();
}

it('prints the pieces as they come', function (): void {
    $output = new BufferedOutput();
    $stream = new TerminalStream($output);
    $stream->write("Tests: 2 passed\n");

    expect($output->fetch())->toBe("Tests: 2 passed\n");
});

it('prints a character split between two pieces whole', function (string $character): void {
    $pieces = str_split("  {$character} it lists the posts\n");

    expect(streamed(...$pieces))->toBe("  {$character} it lists the posts\n");
})->with(['two bytes' => 'é', 'three bytes' => '✓', 'four bytes' => '🙂']);

it('joins a carriage return and its line feed that arrive apart', function (): void {
    expect(streamed("passed\r", "\nnext"))->toBe("passed\nnext");
});

it('shows control characters and console markup instead of acting on them', function (): void {
    expect(streamed("\e[2J<error>red</error>\n"))->toBe("\u{241B}[2J<error>red</error>\n");
});

it('prints what was held back when the program ends in the middle of a character', function (): void {
    expect(streamed("cut \xE2\x9C"))->toBe('cut ?');
});
