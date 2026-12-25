<?php

declare(strict_types=1);

use Nexus\Laravel\ModelCasts;

/**
 * @return list<string> each cast, then the casts mergeCasts() may add, the casts Nexus cannot
 *                      read and the doubt
 */
function describeCasts(ModelCasts $casts): array
{
    $lines = [];

    foreach ($casts->casts as $attribute => $cast) {
        $lines[] = "{$attribute}: {$cast}";
    }

    foreach ($casts->merged as $attribute => $merged) {
        $lines[] = "{$attribute} may merge: " . implode(', ', $merged);
    }

    foreach ($casts->unreadable as $attribute => $location) {
        $lines[] = "{$attribute} unreadable at {$location}";
    }

    if ($casts->doubt !== null) {
        $lines[] = "doubt at {$casts->doubt->location}: {$casts->doubt->reason}";
    }

    return $lines;
}

it('reads the casts of a model', function (array $sources, array $expected): void {
    expect(describeCasts(readCasts($sources)))->toBe($expected);
})->with('casts');

it('reads a cast that names itself or doubles at every step as one it cannot read, and does not follow it forever', function (string $constants): void {
    expect(describeCasts(readCasts(['Post' => "class Post extends Model\n{\n{$constants}\n\n    protected \$casts = ['title' => self::CAST];\n}"])))
        ->toBe(['title unreadable at app/Models/Post.php:' . (substr_count($constants, "\n") + 14)]);
})->with([
    'a constant that names itself' => ["    private const string CAST = self::CAST . ':x';"],
    'constants that double the one before' => [implode("\n", [
        '    private const string C0 = MoneyCast::class;',
        ...array_map(static fn(int $level): string => sprintf('    private const string C%d = self::C%d . self::C%d;', $level, $level - 1, $level - 1), range(1, 40)),
        '    private const string CAST = self::C40;',
    ])],
]);

it('reads casts that spread themselves as casts it cannot read, and does not follow them forever', function (): void {
    expect(describeCasts(readCasts(['Post' => <<<'PHP'
        class Post extends Model
        {
            private const array CASTS = [...self::CASTS, 'title' => 'string'];

            protected $casts = self::CASTS;
        }
        PHP])))->toBe(['doubt at app/Models/Post.php:14: Cannot read the $casts of App\Models\Post: Nexus reads an array.']);
});

it('reads parent::casts() once, however many times a casts() method calls it', function (): void {
    $sources = ['Base0' => "abstract class Base0 extends Model\n{\n    protected \$casts = ['title' => 'string'];\n}"];

    foreach (range(1, 40) as $level) {
        $sources["Base{$level}"] = sprintf("abstract class Base%d extends Base%d\n{\n    protected function casts(): array\n    {\n        return array_merge(parent::casts(), parent::casts());\n    }\n}", $level, $level - 1);
    }

    $sources['Post'] = 'class Post extends Base40 {}';

    expect(describeCasts(readCasts($sources)))->toBe(['title: string']);
});

it('remembers the entry that names a cast of each attribute last', function (): void {
    $casts = readCasts([
        'Post' => <<<'PHP'
            class Post extends Content
            {
                use HasTitle;

                protected function casts(): array
                {
                    return [
                        ...parent::casts(),
                        'views' => 'string',
                        'summary' => static::summaryCast(),
                    ];
                }
            }
            PHP,
        'Content' => <<<'PHP'
            abstract class Content extends Model
            {
                protected function casts(): array
                {
                    return ['views' => 'integer', 'rating' => 'float'];
                }
            }
            PHP,
        'HasTitle' => <<<'PHP'
            trait HasTitle
            {
                public function initializeHasTitle(): void
                {
                    $this->mergeCasts([
                        'title' => 'string',
                    ]);
                }
            }
            PHP,
    ]);

    expect(array_map(strval(...), $casts->locations))->toBe([
        'views' => 'app/Models/Post.php:18',
        'rating' => 'app/Models/Content.php:14',
        'summary' => 'app/Models/Post.php:19',
        'title' => 'app/Models/HasTitle.php:15',
    ]);
});
