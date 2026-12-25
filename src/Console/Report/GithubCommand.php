<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Console\TerminalText;

/**
 * How the GitHub report writes a workflow command, such as
 * `::error file=app/Models/Post.php,line=9,title=nullable-column-accessor::...`, which GitHub
 * Actions shows as an annotation on that line. Text from the project shows control characters
 * as symbols and is escaped as the runner reads it, so that it cannot end the command or start
 * one of its own on a new line.
 *
 * @see https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-commands
 */
final class GithubCommand
{
    /**
     * An annotation that fails the review of the line.
     *
     * @param array<string, string|int> $properties such as file, line and title
     */
    public static function error(array $properties, string $message): string
    {
        return self::command('error', $properties, $message);
    }

    /**
     * An annotation that warns about the line.
     *
     * @param array<string, string|int> $properties such as file, line and title
     */
    public static function warning(array $properties, string $message): string
    {
        return self::command('warning', $properties, $message);
    }

    /**
     * An annotation that only tells about the line.
     *
     * @param array<string, string|int> $properties such as file, line and title
     */
    public static function notice(array $properties, string $message): string
    {
        return self::command('notice', $properties, $message);
    }

    /**
     * @param array<string, string|int> $properties
     */
    private static function command(string $name, array $properties, string $message): string
    {
        $pairs = array_map(
            static fn(string $property, string|int $value): string => "{$property}=" . self::escape((string) $value, [':' => '%3A', ',' => '%2C']),
            array_keys($properties),
            $properties,
        );

        return "::{$name}" . ($pairs === [] ? '' : ' ' . implode(',', $pairs)) . '::' . self::escape($message);
    }

    /**
     * The text as the runner reads it back: a percent sign and the line breaks encoded, and
     * in a property also the colon and the comma that would end it.
     *
     * @param array<string, string> $more what else to encode
     */
    private static function escape(string $text, array $more = []): string
    {
        return strtr(TerminalText::visible($text), ['%' => '%25', "\r" => '%0D', "\n" => '%0A', ...$more]);
    }
}
