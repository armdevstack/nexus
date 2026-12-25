<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;

/**
 * The attributes of the post that has everything the cases of
 * tests/Datasets/ResourceFields.php read; it also has an author, comments and a pivot of
 * `post_tag` loaded, and appends `excerpt`.
 */
const FULL_POST = [
    'id' => 7,
    'title' => 'Hello',
    'summary' => 'Short',
    'votes' => 3,
    'is_admin' => true,
    'is_hidden' => true,
    'comments_count' => 2,
    'comments_sum_votes' => 5,
    'comments_exists' => true,
];

/**
 * The Post of every case, whose accessor lets the full post append `excerpt`.
 */
const FIELDS_POST = "class Post extends Model\n{\n    protected function excerpt(): Attribute\n    {\n        return Attribute::get(fn () => 'An excerpt');\n    }\n}";

/**
 * The post that has every attribute and relation the cases read.
 */
function fullPost(Model $bare): Model
{
    $post = $bare->newInstance()->setRawAttributes(FULL_POST);
    $post->setRelation('author', $bare->newInstance()->setRawAttributes(['title' => 'Author']));
    $post->setRelation('comments', new Collection([$bare->newInstance()->setRawAttributes(['id' => 1, 'summary' => 'A comment'])]));
    $post->setRelation('pivot', new Pivot()->setTable('post_tag'));

    return $post->setAppends(['excerpt']);
}

/**
 * The JSON the resource gives, as `json_encode()` writes what `resolve()` returns, decoded.
 *
 * @return array<mixed>
 */
function resolvedJson(JsonResource $resource): array
{
    $request = Request::create('/');
    // A nested resource resolves itself with the request the container gives.
    $container = Container::getInstance();
    $container->instance('request', $request);

    try {
        $json = json_decode(json_encode($resource->resolve($request), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    } finally {
        $container->forgetInstance('request');
    }

    return is_array($json) ? $json : throw new LogicException('The resource gives no object.');
}

/**
 * Requires the JSON to have every field the object always has, no field it does not name
 * unless it says it may have others, and each field a value as the object tells it.
 *
 * @param array<mixed> $json
 *
 * @return list<string> the paths of the fields of the object the JSON lacks
 */
function compareFields(ObjectValue $object, array $json, string $path = ''): array
{
    $named = array_map(static fn(ResourceField $field): string => $field->name, $object->fields);
    $missing = [];

    if ($object->doubt === null) {
        expect(array_values(array_diff(array_map(strval(...), array_keys($json)), $named)))->toBe([], "{$path} has fields Nexus does not name");
    }

    foreach ($object->fields as $field) {
        if (! array_key_exists($field->name, $json)) {
            expect($field->optional)->toBeTrue("{$path}{$field->name} is always there, says Nexus");
            $missing[] = $path . $field->name;

            continue;
        }

        array_push($missing, ...compareValue($field->value, $json[$field->name], $path . $field->name));
    }

    return $missing;
}

/**
 * Requires an object to have its fields as the value tells them, and a scalar to be of a
 * type it tells.
 *
 * @return list<string> the paths of the fields of an object the JSON lacks
 */
function compareValue(FieldValue $value, mixed $json, string $path): array
{
    if ($value instanceof ObjectValue) {
        expect($json)->toBeArray();

        return compareFields($value, (array) $json, "{$path}.");
    }

    $types = scalarTypes($value);
    $given = match (true) {
        is_int($json) => ['integer', 'number'],
        is_float($json) => ['number'],
        is_string($json) => ['string'],
        is_bool($json) => ['boolean'],
        $json === null => ['null'],
        default => ['array'],
    };

    expect($types === null || array_intersect($given, $types) !== [])->toBeTrue("{$path} is " . implode(' or ', $types ?? []) . ', says Nexus');

    return [];
}

/**
 * @return list<string>|null the JSON types of a value made of scalars only; null for another
 */
function scalarTypes(FieldValue $value): ?array
{
    $members = $value instanceof UnionValue ? $value->members : [$value];

    return array_all($members, static fn(FieldValue $member): bool => $member instanceof ScalarValue)
        ? array_map(static fn(FieldValue $member): string => $member->key(), $members)
        : null;
}

/**
 * @return list<string> the paths of the fields of the object, and of the objects it holds,
 *                      that it may lack
 */
function optionalFields(ObjectValue $object, string $path = ''): array
{
    $paths = [];

    foreach ($object->fields as $field) {
        $paths = $field->optional ? [...$paths, $path . $field->name] : $paths;
        $paths = $field->value instanceof ObjectValue ? [...$paths, ...optionalFields($field->value, "{$path}{$field->name}.")] : $paths;
    }

    return $paths;
}

it('reads the fields a real resource gives', function (array $sources): void {
    $sources = ['Post' => FIELDS_POST, ...$sources];
    $object = readResourceFields($sources);

    // Where Nexus can name no field, it says why instead; there is nothing to compare.
    if ($object->fields === []) {
        expect($object->doubt)->not->toBeNull();

        return;
    }

    $bare = conformanceModel($sources, 'ResourceFields');
    $resource = substr($bare::class, 0, (int) strrpos($bare::class, '\\')) . '\PostResource';
    $missing = [];

    foreach ([$bare, fullPost($bare)] as $post) {
        $instance = new $resource($post);
        expect($instance)->toBeInstanceOf(JsonResource::class);
        array_push($missing, ...compareFields($object, resolvedJson($instance)));
    }

    // Each field Nexus says the JSON may lack, one of the two posts lacks.
    expect(array_values(array_diff(optionalFields($object), $missing)))->toBe([]);
})->with('resource fields');
