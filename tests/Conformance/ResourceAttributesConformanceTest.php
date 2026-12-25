<?php

declare(strict_types=1);

use Illuminate\Http\Request;

/**
 * Stands for what a resource wraps, and records every attribute the resource asks it for,
 * whether as a property or as an element.
 *
 * @implements ArrayAccess<string, null>
 */
final class ResourceReadRecorder implements ArrayAccess
{
    /**
     * @var list<string>
     */
    public array $read = [];

    /**
     * Records the property and gives null, as a model does for an attribute it lacks.
     */
    public function __get(string $name): mixed
    {
        $this->read[] = $name;

        return null;
    }

    /**
     * Ignores a write: only reads are recorded.
     */
    public function __set(string $name, mixed $value): void {}

    /**
     * Records the property; no property is set.
     */
    public function __isset(string $name): bool
    {
        $this->read[] = $name;

        return false;
    }

    /**
     * Records the element; no element exists.
     */
    public function offsetExists(mixed $offset): bool
    {
        $this->read[] = (string) $offset;

        return false;
    }

    /**
     * Records the element and gives null.
     */
    public function offsetGet(mixed $offset): mixed
    {
        $this->read[] = (string) $offset;

        return null;
    }

    /**
     * Ignores a write: resources only read.
     */
    public function offsetSet(mixed $offset, mixed $value): void {}

    /**
     * Ignores an unset: resources only read.
     */
    public function offsetUnset(mixed $offset): void {}
}

it('reads the attributes a real resource asks what it wraps for', function (array $sources, array|string $expected): void {
    $sources = ['Post' => 'class Post extends Model {}', ...$sources];
    $attributes = readResourceAttributes($sources);

    // Where Nexus cannot tell, it says so instead; there is nothing to compare.
    if ($attributes->doubt !== null) {
        expect($expected)->toBeString();

        return;
    }

    $post = conformanceModel($sources, 'ResourceAttributes');
    $resource = substr($post::class, 0, (int) strrpos($post::class, '\\')) . '\PostResource';
    $recorder = new ResourceReadRecorder();
    new $resource($recorder)->toArray(Request::create('/'));
    $asked = array_values(array_unique($recorder->read));
    $read = array_map(strval(...), array_keys($attributes->names));
    sort($asked, SORT_STRING);
    sort($read, SORT_STRING);

    expect($read)->toBe($asked);
})->with('resource attributes');
