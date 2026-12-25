<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Console\TerminalText;
use Nexus\Diagnostics\Diagnostic;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Edge;
use Nexus\Graph\Node;

/**
 * How the JSON reports write values, so every report reads the same way.
 */
final class Json
{
    /**
     * Slashes and Unicode as they are, invalid UTF-8 replaced, and an error thrown, not
     * returned.
     */
    private const int FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /**
     * Pretty-prints the report with slashes and Unicode as they are, invalid UTF-8 replaced,
     * and every control character a terminal acts on, or reorders text by, escaped.
     *
     * @param array<string, mixed> $report
     */
    public static function encode(array $report): string
    {
        $json = json_encode($report, JSON_PRETTY_PRINT | self::FLAGS);

        return strtr($json, self::controlEscapes());
    }

    /**
     * A string quoted as JSON, escaped as encode() escapes it, as the TypeScript contract
     * writes a field whose name is no identifier.
     */
    public static function string(string $text): string
    {
        return strtr(json_encode($text, self::FLAGS), self::controlEscapes());
    }

    /**
     * A diagnostic as both JSON reports write it: its severity, source, location (null when
     * unknown) and message.
     *
     * @return array<string, mixed>
     */
    public static function diagnostic(Diagnostic $diagnostic): array
    {
        return [
            'severity' => $diagnostic->severity->value,
            'source' => $diagnostic->source,
            'location' => $diagnostic->location === null ? null : (string) $diagnostic->location,
            'message' => $diagnostic->message,
        ];
    }

    /**
     * A node as the JSON reports write it: its id, kind, label, attributes and location (null
     * when unknown).
     *
     * @return array<string, mixed>
     */
    public static function node(Node $node): array
    {
        return [
            'id' => $node->id->value,
            'kind' => $node->kind->value,
            'label' => $node->label,
            'attributes' => (object) $node->attributes,
            'location' => $node->location === null ? null : (string) $node->location,
        ];
    }

    /**
     * An edge as the JSON reports write it: its source, target, kind, confidence and the line
     * that states it (null when none does).
     *
     * @return array<string, mixed>
     */
    public static function edge(Edge $edge): array
    {
        return [
            'source' => $edge->source->value,
            'target' => $edge->target->value,
            'kind' => $edge->kind->value,
            'confidence' => $edge->confidence->value,
            'evidence' => $edge->evidence === null ? null : (string) $edge->evidence,
        ];
    }

    /**
     * A doubt as JSON: where Nexus could not tell, null when nowhere in particular, and why.
     *
     * @return array{location: string|null, reason: string}
     */
    public static function doubt(Doubt $doubt): array
    {
        return ['location' => $doubt->location === null ? null : (string) $doubt->location, 'reason' => $doubt->reason];
    }

    /**
     * json_encode() escapes the C0 controls but leaves DEL and, with unescaped Unicode, the C1
     * and bidirectional controls as they are. A terminal acts on some of those (U+009B starts
     * a control sequence) and may reorder text by the others, so they are escaped as well: the
     * decoded value stays the same.
     *
     * @return array<string, string>
     */
    private static function controlEscapes(): array
    {
        $escapes = ["\x7F" => '\u007f'];

        for ($code = 0x80; $code <= 0x9F; $code++) {
            $escapes["\xC2" . chr($code)] = sprintf('\u%04x', $code);
        }

        foreach (TerminalText::BIDI_CONTROLS as $control) {
            $escapes[$control] = sprintf('\u%04x', mb_ord($control));
        }

        return $escapes;
    }
}
