<?php

declare(strict_types=1);

namespace Nexus\Console;

use Symfony\Component\Console\Output\OutputInterface;

/**
 * Prints what a program of the project prints, such as its test runner, as it arrives and made
 * safe the way {@see TerminalText} makes it. The output comes in pieces that can end inside a
 * UTF-8 character or between a carriage return and its line feed, so such an end is held back
 * until the next piece completes it.
 */
final class TerminalStream
{
    private string $held = '';

    /**
     * @param OutputInterface $output where the text goes
     */
    public function __construct(
        private readonly OutputInterface $output,
    ) {}

    /**
     * Prints the piece, except for an unfinished end, which waits for the next piece.
     */
    public function write(string $piece): void
    {
        $text = $this->held . $piece;
        $cut = strlen($text) - $this->unfinishedLength($text);
        $this->held = substr($text, $cut);
        $this->print(substr($text, 0, $cut));
    }

    /**
     * Prints whatever was held back, once the program has finished.
     */
    public function finish(): void
    {
        $this->print($this->held);
        $this->held = '';
    }

    private function print(string $text): void
    {
        if ($text !== '') {
            $this->output->write(TerminalText::escape($text));
        }
    }

    /**
     * The length of the end of the text that the next piece may complete: a carriage return,
     * or the first bytes of a UTF-8 character that needs more.
     */
    private function unfinishedLength(string $text): int
    {
        if (str_ends_with($text, "\r")) {
            return 1;
        }

        for ($length = 1; $length <= min(3, strlen($text)); $length++) {
            $byte = ord($text[strlen($text) - $length]);

            // A continuation byte (10xxxxxx): the character starts further back.
            if (($byte & 0xC0) === 0x80) {
                continue;
            }

            return $length < $this->characterLength($byte) ? $length : 0;
        }

        return 0;
    }

    /**
     * How many bytes the UTF-8 character that starts with the byte has; 1 for ASCII and for a
     * byte that starts no character.
     */
    private function characterLength(int $byte): int
    {
        return match (true) {
            $byte >= 0xF8 => 1,
            $byte >= 0xF0 => 4,
            $byte >= 0xE0 => 3,
            $byte >= 0xC0 => 2,
            default => 1,
        };
    }
}
