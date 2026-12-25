<?php

declare(strict_types=1);

use Illuminate\Database\Connection;

/**
 * Loads a post with a value in each column and one with null wherever a column allows it,
 * with an author and a comment, and writes the attribute of each with json_encode(), as a
 * resource that gives `$this->attribute` does.
 *
 * @return list<mixed> the JSON of the attribute of each post, decoded
 */
function attributeJsonForReal(string $attribute): array
{
    return withRealDatabase(ATTRIBUTE_JSON_SCHEMA, static function (Connection $connection) use ($attribute): array {
        $connection->table('users')->insert(['name' => 'Ann']);
        $connection->table('posts')->insert([
            ['user_id' => 1, 'title' => 'A title', 'summary' => 'A summary', 'published' => true, 'price' => 9.99, 'views' => 3,
                'options' => '{"pinned":true}', 'status' => 'draft', 'created_at' => '2025-01-01 00:00:00', 'updated_at' => '2025-01-01 00:00:00', 'deleted_at' => '2025-01-02 00:00:00'],
            ['user_id' => null, 'title' => 'B title', 'summary' => null, 'published' => false, 'price' => null, 'views' => 0,
                'options' => null, 'status' => null, 'created_at' => null, 'updated_at' => null, 'deleted_at' => null],
        ]);
        $connection->table('comments')->insert(['post_id' => 1]);
        $posts = conformanceModel(ATTRIBUTE_JSON_MODELS, 'AttributeJson')->newQueryWithoutScopes()->orderBy('id')->get();

        return $posts->map(static fn(object $post): mixed => json_decode((string) json_encode($post->getAttribute($attribute))))->all();
    });
}

it('gives JSON of the type Nexus tells for each attribute', function (string $attribute): void {
    $value = readAttributeJson($attribute)->value;

    foreach (attributeJsonForReal($attribute) as $json) {
        expect(jsonConforms($value, $json))->toBeTrue(json_encode($json) . " is no {$value->key()}");
    }
})->with('attribute json');
