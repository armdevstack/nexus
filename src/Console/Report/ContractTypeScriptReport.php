<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Api\ApiContract;
use Nexus\Console\TerminalText;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;
use Nexus\Laravel\ResourceValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Override;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The contract as TypeScript for the code of API clients: an exported type of the JSON each
 * API resource gives, named by its class, a nested resource by the name of its type, with why
 * Nexus cannot tell more of it in the comment above. A value Nexus cannot tell is `unknown`.
 * The warnings of the analysis go to standard error.
 */
final readonly class ContractTypeScriptReport implements ContractReport
{
    /**
     * The names TypeScript keeps for its own types, which the type of a resource cannot take.
     */
    private const array RESERVED = ['any', 'bigint', 'boolean', 'never', 'null', 'number', 'object', 'string', 'symbol', 'undefined', 'unknown', 'void'];

    /**
     * One level of the fields of an object.
     */
    private const string INDENT = '    ';

    /**
     * @param string $version the version of Nexus the first comment names
     */
    public function __construct(
        private string $version,
    ) {}

    /**
     * Prints a module of one type for each resource, in the order of their classes.
     */
    #[Override]
    public function render(AnalysisResult $analysis, ApiContract $contract, SymfonyStyle $io): void
    {
        foreach (AnalysisWarnings::lines($analysis->diagnostics) as $warning) {
            $io->getErrorStyle()->warning($warning);
        }

        $names = self::names(array_keys($contract->resources));
        $types = [];

        foreach ($contract->resources as $class => $json) {
            $types[] = self::comment($class, $json->doubts) . "export type {$names[$class]} = " . self::type($json->value, $names, 0) . ';';
        }

        $project = TerminalText::line(basename($analysis->project->root));
        $io->writeln([
            "// The JSON the API resources of {$project} give, read from its source by Nexus for Laravel {$this->version}.",
            '// Run `nexus contract --format=typescript` again rather than edit this file.',
            '',
            implode("\n\n", $types),
        ], OutputInterface::OUTPUT_RAW);
    }

    /**
     * The name of the type of each class: its short name, or, where two classes share one, the
     * whole class with underscores for the backslashes; any byte TypeScript does not take in a
     * name an underscore, a name TypeScript keeps for itself followed by one, and a name
     * another class took first followed by `$` and a number.
     *
     * @param list<string> $classes
     *
     * @return array<string, string>
     */
    private static function names(array $classes): array
    {
        $short = array_map(static fn(string $class): string => substr((string) strrchr("\\{$class}", '\\'), 1), $classes);
        $shared = array_count_values($short);
        $names = [];

        foreach ($classes as $index => $class) {
            $name = (string) preg_replace('/[^A-Za-z0-9_]/', '_', $shared[$short[$index]] === 1 ? $short[$index] : strtr($class, '\\', '_'));
            $name = in_array($name, self::RESERVED, true) ? "{$name}_" : $name;
            $names[$class] = in_array($name, $names, true) ? "{$name}\$" . count($names) : $name;
        }

        return $names;
    }

    /**
     * The comment of the type: the class, then each doubt, project text kept on one line and
     * inside the comment.
     *
     * @param list<Doubt> $doubts
     */
    private static function comment(string $class, array $doubts): string
    {
        $lines = ["The JSON of {$class}."];

        if ($doubts !== []) {
            $lines = [...$lines, '', 'Nexus for Laravel cannot tell all of it:', ...array_map(
                static fn(Doubt $doubt): string => '- ' . ($doubt->location === null ? '' : "{$doubt->location} ") . $doubt->reason,
                $doubts,
            )];
        }

        return "/**\n" . implode('', array_map(
            static fn(string $line): string => rtrim(' * ' . str_replace('*/', '*\\/', TerminalText::line($line))) . "\n",
            $lines,
        )) . " */\n";
    }

    /**
     * The TypeScript type of a value: a number for an integer, a union of the types of its
     * members, an array of the type of its items, an object of its fields, and a resource by
     * the type of its class. A value Nexus cannot tell is `unknown`.
     *
     * @param array<string, string> $names
     * @param int $depth how many objects hold the value, for the indentation of its fields
     */
    private static function type(FieldValue $value, array $names, int $depth): string
    {
        return match (true) {
            $value instanceof ScalarValue => $value === ScalarValue::Integer ? 'number' : $value->value,
            $value instanceof UnionValue => implode(' | ', array_unique(array_map(
                static fn(FieldValue $member): string => self::type($member, $names, $depth),
                $value->members,
            ))),
            $value instanceof ListValue => self::arrayOf(self::type($value->items, $names, $depth)),
            $value instanceof ObjectValue => self::object($value, $names, $depth),
            $value instanceof ResourceValue => self::nested($value, $names),
            default => 'unknown',
        };
    }

    /**
     * An array of the type, in parentheses where it is a union.
     */
    private static function arrayOf(string $type): string
    {
        return str_contains($type, ' | ') ? "({$type})[]" : "{$type}[]";
    }

    /**
     * An object of its fields, with a string index of `unknown` where it may have fields Nexus
     * cannot name. One that may go without every field may also be `[]`, as PHP writes an
     * empty array, and one with no field at all is only that.
     *
     * @param array<string, string> $names
     */
    private static function object(ObjectValue $object, array $names, int $depth): string
    {
        $indent = str_repeat(self::INDENT, $depth + 1);
        $lines = array_map(
            static fn(ResourceField $field): string => $indent . self::key($field->name) . ($field->optional ? '?' : '') . ': ' . self::type($field->value, $names, $depth + 1) . ';',
            $object->fields,
        );
        $lines = $object->doubt === null ? $lines : [...$lines, "{$indent}[field: string]: unknown;"];

        if ($lines === []) {
            return '[]';
        }

        $type = "{\n" . implode("\n", $lines) . "\n" . str_repeat(self::INDENT, $depth) . '}';

        return array_any($object->fields, static fn(ResourceField $field): bool => !$field->optional) ? $type : "{$type} | []";
    }

    /**
     * The name of a field: as it is where it is an identifier, else quoted.
     */
    private static function key(string $name): string
    {
        return preg_match('/^[A-Za-z_$][A-Za-z0-9_$]*$/', $name) === 1 ? $name : Json::string($name);
    }

    /**
     * A resource inside another: the type of its class, an array of it for a collection, or
     * null too where what it wraps may be null. A class with no type in the contract is
     * `unknown`.
     *
     * @param array<string, string> $names
     */
    private static function nested(ResourceValue $resource, array $names): string
    {
        $name = $names[$resource->class] ?? null;

        return match (true) {
            $name === null => 'unknown',
            $resource->collection => "{$name}[]",
            $resource->givesNull() => "{$name} | null",
            default => $name,
        };
    }
}
