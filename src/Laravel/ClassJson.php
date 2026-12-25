<?php

declare(strict_types=1);

namespace Nexus\Laravel;

use Nexus\Php\ClassIndex;

/**
 * Tells the JSON json_encode() writes for an instance of a class: a string for a Carbon date
 * and for Laravel's Stringable and Uri, which serialize themselves so, an empty object for an
 * HtmlString, which has no public property, and the value of the case for a backed enum of the
 * project.
 */
final readonly class ClassJson
{
    /**
     * The classes and interfaces whose instances jsonSerialize() writes as a string, in
     * lowercase.
     */
    private const array STRINGS = [
        'carbon\carbon',
        'carbon\carbonimmutable',
        'carbon\carboninterface',
        'illuminate\support\carbon',
        'illuminate\support\stringable',
        'illuminate\support\uri',
    ];

    private const string HTML_STRING = 'illuminate\support\htmlstring';

    /**
     * @param string $class fully qualified
     *
     * @return FieldValue the JSON of an instance; unknown for a class whose instances Nexus
     *                    cannot tell, and for a pure enum, which json_encode() cannot write
     */
    public function of(ClassIndex $classes, string $class): FieldValue
    {
        $name = strtolower(ltrim($class, '\\'));

        return match (true) {
            in_array($name, self::STRINGS, true) => ScalarValue::String,
            $name === self::HTML_STRING => new ObjectValue(),
            $classes->isEnum($class) => match ($classes->enumBacking($class)) {
                'int' => ScalarValue::Integer,
                'string' => ScalarValue::String,
                default => new UnknownValue(),
            },
            default => new UnknownValue(),
        };
    }
}
