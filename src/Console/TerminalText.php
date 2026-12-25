<?php

declare(strict_types=1);

namespace Nexus\Console;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Text from the analyzed project, made safe to print: no console markup, no terminal
 * control sequences, which could change the title, clear the screen or hide lines, and no
 * bidirectional controls, which could make a name read as another.
 */
final class TerminalText
{
    /**
     * The characters of Unicode's Bidi_Control property. They reorder the text around them on
     * screen, so that a file name or a message shows other text than it holds (Trojan Source,
     * CVE-2021-42574).
     */
    public const array BIDI_CONTROLS = [
        "\u{061C}", "\u{200E}", "\u{200F}",
        "\u{202A}", "\u{202B}", "\u{202C}", "\u{202D}", "\u{202E}",
        "\u{2066}", "\u{2067}", "\u{2068}", "\u{2069}",
    ];

    private const string REPLACEMENT = "\u{FFFD}";

    /**
     * The text with invalid UTF-8 and bidirectional controls replaced, Windows line endings
     * made line feeds, every other control character shown as a visible symbol, and console
     * markup escaped.
     */
    public static function escape(string $text): string
    {
        return OutputFormatter::escape(self::visible($text));
    }

    /**
     * The text as {@see self::escape()} makes it, on one line: a line feed shows as ␤, so that
     * a name or a message from the project cannot start a line of its own that passes for one
     * of the report's.
     */
    public static function line(string $text): string
    {
        return OutputFormatter::escape(self::visibleLine($text));
    }

    /**
     * The text with invalid UTF-8 and bidirectional controls replaced, Windows line endings
     * made line feeds and every other control character shown as a visible symbol, for output
     * that is not the console's, such as Markdown, and for the blocks of SymfonyStyle, such as
     * an error, which escape console markup themselves.
     */
    public static function visible(string $text): string
    {
        $text = str_replace("\r\n", "\n", mb_scrub($text, 'UTF-8'));

        return strtr($text, self::visibleControls());
    }

    /**
     * The text as {@see self::visible()} makes it, on one line, as {@see self::line()} does.
     */
    public static function visibleLine(string $text): string
    {
        return str_replace("\n", "\u{2424}", self::visible($text));
    }

    /**
     * Every control character except the line feed, mapped to its Unicode control picture
     * (ESC becomes ␛) or, for the C1 range and the bidirectional controls, which have none, to
     * the replacement character.
     *
     * @return array<string, string>
     */
    private static function visibleControls(): array
    {
        $controls = ["\x7F" => "\u{2421}"];

        foreach (range(0x00, 0x1F) as $code) {
            $controls[chr($code)] = "\xE2\x90" . chr(0x80 + $code);
        }

        foreach (range(0x80, 0x9F) as $code) {
            $controls["\xC2" . chr($code)] = self::REPLACEMENT;
        }

        foreach (self::BIDI_CONTROLS as $control) {
            $controls[$control] = self::REPLACEMENT;
        }

        unset($controls["\n"]);

        return $controls;
    }
}
