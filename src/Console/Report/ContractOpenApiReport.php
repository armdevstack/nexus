<?php

declare(strict_types=1);

namespace Nexus\Console\Report;

use Nexus\Analysis\AnalysisResult;
use Nexus\Api\ApiContract;
use Nexus\Api\TypedValue;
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
 * The contract as an OpenAPI 3.1 document for tools that build clients and documentation: in
 * its components a schema of the JSON each API resource gives, a nested resource as a
 * reference to the schema of its class, with why Nexus cannot tell more of it as
 * `x-nexus-doubts`. It has no paths, as Nexus does not tell yet which route gives which
 * resource. The warnings of the analysis go to standard error.
 */
final readonly class ContractOpenApiReport implements ContractReport
{
    /**
     * The version of OpenAPI the document follows, whose schemas are JSON Schema 2020-12.
     */
    private const string OPENAPI = '3.1.0';

    /**
     * Where a reference to the schema of a resource points, before its name.
     */
    private const string SCHEMAS = '#/components/schemas/';

    /**
     * The schema of `[]`, the JSON PHP writes for an array with no field.
     */
    private const array EMPTY_ARRAY = ['type' => 'array', 'maxItems' => 0];

    /**
     * @param string $version the version of Nexus the description names
     */
    public function __construct(
        private string $version,
    ) {}

    /**
     * Prints the document, each resource under a name made of its class, the namespace
     * separators turned into dots.
     */
    #[Override]
    public function render(AnalysisResult $analysis, ApiContract $contract, SymfonyStyle $io): void
    {
        foreach (AnalysisWarnings::lines($analysis->diagnostics) as $warning) {
            $io->getErrorStyle()->warning($warning);
        }

        $names = self::names(array_keys($contract->resources));
        $schemas = [];

        foreach ($contract->resources as $class => $json) {
            $schemas[$names[$class]] = self::resource($json, $names);
        }

        $io->writeln(Json::encode([
            'openapi' => self::OPENAPI,
            'info' => [
                'title' => basename($analysis->project->root) . ' API resources',
                'version' => 'unversioned',
                'description' => "The JSON the API resources of the project give, read from its source by Nexus for Laravel {$this->version}.",
            ],
            'components' => ['schemas' => (object) $schemas],
        ]), OutputInterface::OUTPUT_RAW);
    }

    /**
     * The name of the schema of each class, as OpenAPI allows it: letters, digits, `.`, `_`
     * and `-`, any other byte of the class an underscore, and a class whose name another one
     * took first ending in `-` and a number.
     *
     * @param list<string> $classes
     *
     * @return array<string, string>
     */
    private static function names(array $classes): array
    {
        $names = [];

        foreach ($classes as $class) {
            $name = (string) preg_replace('/[^A-Za-z0-9._]/', '_', strtr($class, '\\', '.'));
            $names[$class] = in_array($name, $names, true) ? $name . '-' . count($names) : $name;
        }

        return $names;
    }

    /**
     * @param array<string, string> $names
     *
     * @return array<string, mixed>
     */
    private static function resource(TypedValue $json, array $names): array
    {
        return [
            ...self::schema($json->value, $names),
            ...($json->doubts === [] ? [] : ['x-nexus-doubts' => array_map(Json::doubt(...), $json->doubts)]),
        ];
    }

    /**
     * The JSON Schema of a value: a scalar by its type, a union as the types of its scalars
     * and `anyOf` the schemas of the rest, a list of items, an object of its fields, and a
     * resource as the schema of its class. A value Nexus cannot tell takes any JSON.
     *
     * @param array<string, string> $names
     *
     * @return array<string, mixed>
     */
    private static function schema(FieldValue $value, array $names): array
    {
        return match (true) {
            $value instanceof ScalarValue => ['type' => $value->value],
            $value instanceof UnionValue => self::union($value, $names),
            $value instanceof ListValue => ['type' => 'array', 'items' => self::schema($value->items, $names)],
            $value instanceof ObjectValue => self::object($value, $names),
            $value instanceof ResourceValue => self::nested($value, $names),
            default => ['description' => 'Nexus for Laravel cannot tell this JSON.'],
        };
    }

    /**
     * A union: the types of its scalars in one schema, beside the schema of each other member.
     *
     * @param array<string, string> $names
     *
     * @return array<string, mixed>
     */
    private static function union(UnionValue $union, array $names): array
    {
        $scalars = array_filter($union->members, static fn(FieldValue $member): bool => $member instanceof ScalarValue);
        $types = array_values(array_map(static fn(ScalarValue $scalar): string => $scalar->value, $scalars));
        $schemas = array_map(
            static fn(FieldValue $member): array => self::schema($member, $names),
            array_values(array_diff_key($union->members, $scalars)),
        );

        if ($types !== []) {
            $schemas[] = ['type' => count($types) === 1 ? $types[0] : $types];
        }

        return count($schemas) === 1 ? $schemas[0] : ['anyOf' => $schemas];
    }

    /**
     * An object whose fields Nexus names all takes no other. One that may go without every
     * field may also be `[]`, as PHP writes an empty array.
     *
     * @param array<string, string> $names
     *
     * @return array<string, mixed>
     */
    private static function object(ObjectValue $object, array $names): array
    {
        $properties = [];

        foreach ($object->fields as $field) {
            $properties[$field->name] = self::schema($field->value, $names);
        }

        $required = array_values(array_map(
            static fn(ResourceField $field): string => $field->name,
            array_filter($object->fields, static fn(ResourceField $field): bool => !$field->optional),
        ));

        $schema = [
            'type' => 'object',
            ...($properties === [] ? [] : ['properties' => (object) $properties]),
            ...($required === [] ? [] : ['required' => $required]),
            ...($object->doubt === null ? ['additionalProperties' => false] : []),
        ];

        return $required === [] ? ['anyOf' => [$schema, self::EMPTY_ARRAY]] : $schema;
    }

    /**
     * A resource inside another: a reference to the schema of its class, a list of them for a
     * collection, or null too where what it wraps may be null. A class with no schema in the
     * contract takes any JSON.
     *
     * @param array<string, string> $names
     *
     * @return array<string, mixed>
     */
    private static function nested(ResourceValue $resource, array $names): array
    {
        $name = $names[$resource->class] ?? null;

        if ($name === null) {
            return ['description' => "Nexus for Laravel does not tell the JSON of {$resource->class}."];
        }

        $one = ['$ref' => self::SCHEMAS . $name];

        return match (true) {
            $resource->collection => ['type' => 'array', 'items' => $one],
            $resource->givesNull() => ['anyOf' => [$one, ['type' => 'null']]],
            default => $one,
        };
    }
}
