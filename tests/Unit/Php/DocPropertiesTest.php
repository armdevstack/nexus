<?php

declare(strict_types=1);

use Nexus\Diagnostics\Diagnostics;
use Nexus\Php\DocProperty;

/**
 * Reads the doc comment properties of App\Post among the given files.
 *
 * @param array<string, string> $sources the source of each file under app/, without the opening
 *                                       tag and namespace
 *
 * @return array<string, string> by name: "type (null allowed or not) at location", with the
 *                               tag when it is not `@property`
 */
function docPropertiesOf(array $sources): array
{
    $files = [];

    foreach ($sources as $name => $source) {
        $files["app/{$name}.php"] = "<?php\n\nnamespace App;\n\n{$source}\n";
    }

    $root = temporaryProject($files);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));

        return array_map(
            static fn(DocProperty $property): string => ($property->tag === '@property' ? '' : "{$property->tag} ")
                . ($property->type ?? 'write only') . match ($property->allowsNull) {
                    true => ', null',
                    false => '',
                    null => ', null unknown',
                } . " at {$property->location}",
            services()->docProperties()->of($project, $classes, 'App\Post')->properties,
        );
    } finally {
        removeDirectory($root);
    }
}

it('knows whether the type of a @property includes null', function (string $type, bool $allowsNull): void {
    $properties = docPropertiesOf(['Post' => "/**\n * @property {$type} \$value\n */\nclass Post {}"]);

    expect($properties)->toBe(['value' => $type . ($allowsNull ? ', null' : '') . ' at app/Post.php:6']);
})->with([
    'a class' => ['Carbon', false],
    'a builtin type' => ['string', false],
    'a nullable type' => ['?string', true],
    'a union with null' => ['string|null', true],
    'null first, in another case' => ['NULL|int', true],
    'mixed' => ['mixed', true],
    'a generic collection' => ['Collection<int, Post>', false],
    'null inside a generic only' => ['array<string, int|null>', false],
    'an array shape with a nullable key' => ['array{name: string|null}', false],
    'a union of generics' => ['Collection<int, Post>|null', true],
    'empty, which every falsy value is' => ['empty', true],
    'a benevolent union with null' => ['__benevolent<string|null>', true],
    'the keys of an array' => ['key-of<array<string, int>>', false],
    'a constant with a literal value' => ["'draft'", false],
]);

it('cannot tell whether a type the comment does not spell out includes null', function (string $type, string $declarations): void {
    $properties = docPropertiesOf(['Post' => "/**\n{$declarations} * @property {$type} \$value\n */\nclass Post {}"]);

    expect(array_map(static fn(string $property): string => explode(' at ', $property)[0], $properties))->toBe(['value' => "{$type}, null unknown"]);
})->with([
    'a type alias' => ['Status', " * @phpstan-type Status string|null\n"],
    'a type alias of Psalm' => ['Status', " * @psalm-type Status = string|null\n"],
    'an imported type alias' => ['Status', " * @phpstan-import-type Status from Content\n"],
    'an imported type alias named anew' => ['State', " * @phpstan-import-type Status from Content as State\n"],
    'a template' => ['TValue', " * @template TValue\n"],
    'a template of PHPStan in a union' => ['TValue|string', " * @phpstan-template TValue of string|null\n"],
    'the constants of a class' => ['self::STATUS_*', ''],
    'an offset of a type' => ["Content['status']", ''],
    'the values of a type' => ['value-of<Status>', ''],
]);

it('takes a union with null as allowing null, whatever else it holds', function (): void {
    expect(docPropertiesOf(['Post' => "/**\n * @template TValue\n * @property TValue|null \$value\n */\nclass Post {}"]))
        ->toBe(['value' => 'TValue|null, null at app/Post.php:7']);
});

it('reads the tags in the order PHPStan does, the read type winning over a write-only one', function (): void {
    $properties = docPropertiesOf(['Post' => <<<'PHP'
        /**
         * @property-read ?string $title
         * @property string $title
         * @phpstan-property int|null $views
         * @property int $views
         * @property-write string $password
         * @property string $slug
         * @property-write int $slug
         * @property-read string $
         * @method string summary()
         */
        class Post {}
        PHP]);

    expect($properties)->toBe([
        'title' => '@property-read ?string, null at app/Post.php:6',
        'views' => '@phpstan-property int|null, null at app/Post.php:8',
        'slug' => 'string at app/Post.php:11',
        'password' => '@property-write write only at app/Post.php:10',
    ]);
});

it('gives a type written over several lines on one', function (): void {
    expect(docPropertiesOf(['Post' => "/**\n * @property array<\n *     string,\n *     int|null\n * > \$counts\n */\nclass Post {}"]))
        ->toBe(['counts' => 'array< string, int|null > at app/Post.php:6']);
});

it('places a tag at its line when a quoted string before it spans lines', function (): void {
    expect(docPropertiesOf(['Post' => "/**\n * @Table(name=\"posts\n *     archive\")\n * @property string \$title\n */\nclass Post {}"]))
        ->toBe(['title' => 'string at app/Post.php:8']);
});

it('takes a property from the class, then its traits depth first, then its parent', function (): void {
    expect(docPropertiesOf([
        'Post' => "/**\n * @property string \$title\n */\nclass Post extends Content\n{\n    use HasSlug, HasViews;\n}",
        'HasSlug' => "/**\n * @property string \$slug\n * @property int \$title\n */\ntrait HasSlug\n{\n    use HasPath;\n}",
        'HasPath' => "/**\n * @property ?string \$views\n */\ntrait HasPath {}",
        'HasViews' => "/**\n * @property int \$views\n */\ntrait HasViews {}",
        'Content' => "/**\n * @property ?string \$slug\n * @property int \$id\n */\nabstract class Content {}",
        'Unused' => "/**\n * @property int \$other\n */\ntrait Unused {}",
    ]))->toBe([
        'title' => 'string at app/Post.php:6',
        'slug' => 'string at app/HasSlug.php:6',
        'views' => '?string, null at app/HasPath.php:6',
        'id' => 'int at app/Content.php:7',
    ]);
});

it('reads nothing from a class without a doc comment or with tags PHPDoc cannot read', function (): void {
    expect(docPropertiesOf(['Post' => "/**\n * @property \$untyped\n * @property string|\n */\nclass Post {}"]))->toBe([])
        ->and(docPropertiesOf(['Post' => "// @property string \$title\nclass Post {}"]))->toBe([]);
});

it('skips a doc comment too long or too deep to parse safely, and says so', function (string $type, string $reason): void {
    $root = temporaryProject([
        'app/Post.php' => "<?php\n\nnamespace App;\n\n/**\n * @property string \$title\n */\nclass Post extends Content {}\n",
        'app/Content.php' => "<?php\n\nnamespace App;\n\n/**\n * @property {$type} \$summary\n */\nabstract class Content {}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $properties = services()->docProperties()->of($project, services()->classIndexer()->index($project, new Diagnostics()->scope('classes')), 'App\Post');
    } finally {
        removeDirectory($root);
    }

    expect(array_keys($properties->properties))->toBe(['title'])
        ->and($properties->doubt?->reason)->toBe("Cannot read the doc comment of App\\Content: {$reason}")
        ->and((string) $properties->doubt?->location)->toBe('app/Content.php:5');
})->with([
    'nested 65 levels deep' => [str_repeat('array<', 65) . 'string' . str_repeat('>', 65), 'it nests brackets more than 64 levels deep, so Nexus does not parse it.'],
    'longer than 64 KiB' => [implode('|', array_fill(0, 20_000, 'Post')), 'it is longer than 65,536 bytes, so Nexus does not parse it.'],
]);

it('parses a doc comment that nests as deep as the limit', function (): void {
    $type = str_repeat('array<', 64) . 'string' . str_repeat('>', 64);

    expect(docPropertiesOf(['Post' => "/**\n * @property {$type} \$summary\n */\nclass Post {}"]))->toBe(['summary' => "{$type} at app/Post.php:6"]);
});
