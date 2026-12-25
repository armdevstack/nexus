<?php

declare(strict_types=1);

/*
 * Models under app/Models, each written without its opening tag, namespace and imports, and
 * the casts Nexus reads for App\Models\Post: each attribute's cast, the casts mergeCasts() may
 * add, the casts it cannot read, and its doubt. The unit test of Laravel\Casts checks the
 * answers; tests/Conformance loads every model into Eloquent and checks them against
 * getCasts().
 */
dataset('casts', [
    'a $casts property' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected $casts = [
                    'published_at' => 'datetime',
                    'price' => 'decimal:2',
                    'options' => 'array',
                ];
            }
            PHP],
        ['published_at: datetime', 'price: decimal:2', 'options: array'],
    ],
    'a casts() method' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected function casts(): array
                {
                    return [
                        'is_draft' => 'boolean',
                        'views' => 'integer',
                    ];
                }
            }
            PHP],
        ['is_draft: boolean', 'views: integer'],
    ],
    'casts() over $casts, attribute by attribute' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected $casts = ['views' => 'string', 'rating' => 'float'];

                protected function casts(): array
                {
                    return ['views' => 'integer'];
                }
            }
            PHP],
        ['views: integer', 'rating: float'],
    ],
    'casts naming classes, with arguments' => [
        ['Post' => <<<'PHP'
            use Illuminate\Database\Eloquent\Casts\AsCollection;
            use Illuminate\Database\Eloquent\Casts\AsEnumCollection;

            class Post extends Model
            {
                private const string CURRENCY = 'AMD';

                protected function casts(): array
                {
                    return [
                        'status' => Status::class,
                        'tags' => AsCollection::class,
                        'labels' => AsEnumCollection::of(Status::class),
                        'amount' => [MoneyCast::class, 'EUR', 2],
                        'total' => MoneyCast::class . ':USD',
                        'closed_at' => ['datetime', 'Y-m-d'],
                        'balance' => [MoneyCast::class, self::CURRENCY],
                        'single' => [MoneyCast::class],
                    ];
                }
            }
            PHP],
        [
            'status: App\Models\Status',
            'tags: Illuminate\Database\Eloquent\Casts\AsCollection',
            'labels: Illuminate\Database\Eloquent\Casts\AsEnumCollection',
            'amount: App\Models\MoneyCast:EUR,2',
            'total: App\Models\MoneyCast:USD',
            'closed_at: datetime:Y-m-d',
            'balance: App\Models\MoneyCast:AMD',
            'single: App\Models\MoneyCast',
        ],
    ],
    'the casts of a parent, and parent::casts()' => [
        [
            'Content' => <<<'PHP'
                abstract class Content extends Model
                {
                    protected $casts = ['published_at' => 'datetime'];

                    protected function casts(): array
                    {
                        return ['is_draft' => 'boolean'];
                    }
                }
                PHP,
            'Post' => <<<'PHP'
                class Post extends Content
                {
                    protected function casts(): array
                    {
                        return [...parent::casts(), 'views' => 'integer'];
                    }
                }
                PHP,
        ],
        ['published_at: datetime', 'is_draft: boolean', 'views: integer'],
    ],
    'casts() of a parent, where static:: and $this name the model' => [
        [
            'Post' => "class Post extends Content\n{\n    protected const string STATUS = 'integer';\n\n    protected function flagCast(): string\n    {\n        return 'boolean';\n    }\n}",
            'Content' => "abstract class Content extends Model\n{\n    protected const string STATUS = 'string';\n\n    protected function casts(): array\n    {\n        return [\n"
                . "            'status' => static::STATUS,\n            'flag' => \$this->flagCast(),\n            'title' => self::STATUS,\n        ];\n    }\n\n"
                . "    protected function flagCast(): string\n    {\n        return 'string';\n    }\n}",
        ],
        ['title: string', 'status unreadable at app/Models/Content.php:17', 'flag unreadable at app/Models/Content.php:18'],
    ],
    'array_merge() of parent::casts()' => [
        [
            'Content' => <<<'PHP'
                abstract class Content extends Model
                {
                    protected $casts = ['published_at' => 'datetime'];

                    protected function casts(): array
                    {
                        return ['is_draft' => 'boolean'];
                    }
                }
                PHP,
            'Post' => <<<'PHP'
                class Post extends Content
                {
                    protected function casts(): array
                    {
                        return array_merge(parent::casts(), ['is_draft' => 'string', 'views' => 'integer']);
                    }
                }
                PHP,
        ],
        ['published_at: datetime', 'is_draft: string', 'views: integer'],
    ],
    'parent::casts() of Model' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected function casts(): array
                {
                    return array_merge(parent::casts(), ['views' => 'integer']);
                }
            }
            PHP],
        ['views: integer'],
    ],
    'the casts() of a trait' => [
        [
            'HasPublication' => <<<'PHP'
                trait HasPublication
                {
                    protected function casts(): array
                    {
                        return ['published_at' => 'immutable_datetime'];
                    }
                }
                PHP,
            'Post' => <<<'PHP'
                class Post extends Model
                {
                    use HasPublication;

                    protected $casts = ['views' => 'integer'];
                }
                PHP,
        ],
        ['views: integer', 'published_at: immutable_datetime'],
    ],
    'a constant of the model' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                private const array CASTS = ['views' => 'integer'];

                protected $casts = self::CASTS;
            }
            PHP],
        ['views: integer'],
    ],
    'mergeCasts() in the initializer of a trait' => [
        [
            'HasRestartLimit' => <<<'PHP'
                trait HasRestartLimit
                {
                    public function initializeHasRestartLimit(): void
                    {
                        $this->mergeCasts([
                            'restart_count' => 'integer',
                            'last_restart_at' => 'datetime',
                        ]);
                    }
                }
                PHP,
            'Post' => <<<'PHP'
                class Post extends Model
                {
                    use HasRestartLimit;

                    protected $casts = ['restart_count' => 'string', 'views' => 'integer'];
                }
                PHP,
        ],
        ['restart_count: string', 'views: integer', 'restart_count may merge: integer', 'last_restart_at may merge: datetime'],
    ],
    'casts() a trait adaptation picks' => [
        [
            'Post' => "class Post extends Model\n{\n    use CastsDates, CastsFlags {\n        CastsFlags::casts insteadof CastsDates;\n    }\n}",
            'CastsDates' => "trait CastsDates\n{\n    protected function casts(): array\n    {\n        return ['published_at' => 'datetime'];\n    }\n}",
            'CastsFlags' => "trait CastsFlags\n{\n    protected function casts(): array\n    {\n        return ['featured' => 'boolean'];\n    }\n}",
        ],
        ['doubt at app/Models/Post.php:10: Nexus cannot tell which casts() PHP runs: the trait adaptations of App\Models\Post decide it.'],
    ],
    'a cast the source does not spell out' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected function casts(): array
                {
                    return [
                        'views' => 'integer',
                        'status' => $this->statusCast(),
                    ];
                }

                private function statusCast(): string
                {
                    return implode('', ['str', 'ing']);
                }
            }
            PHP],
        ['views: integer', 'status unreadable at app/Models/Post.php:16'],
    ],
    'a cast with an argument the source does not spell out' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected function casts(): array
                {
                    return [
                        'total' => [MoneyCast::class, $this->currency()],
                        'title' => [self::class],
                    ];
                }

                private function currency(): string
                {
                    return strtoupper('usd');
                }
            }
            PHP],
        ['total unreadable at app/Models/Post.php:15', 'title unreadable at app/Models/Post.php:16'],
    ],
    'an integer key, which names no attribute' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected $casts = ['views' => 'integer', 'ignored'];
            }
            PHP],
        ['views: integer'],
    ],
    'a closure inside casts()' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected function casts(): array
                {
                    $upper = static function (string $value): string {
                        return strtoupper($value);
                    };

                    return ['views' => 'integer'];
                }
            }
            PHP],
        ['views: integer'],
    ],
    'no casts' => [
        ['Post' => 'class Post extends Model {}'],
        [],
    ],
    'casts() with a return before its end' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected function casts(): array
                {
                    if (PHP_INT_SIZE === 4) {
                        return [];
                    }

                    return ['views' => 'integer'];
                }
            }
            PHP],
        ['doubt at app/Models/Post.php:12: Cannot read what App\Models\Post::casts() returns: Nexus reads a method whose only return, at its end, gives an array, parent::casts() or array_merge() of those.'],
    ],
    'casts() that returns a variable' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected function casts(): array
                {
                    $casts = ['views' => 'integer'];

                    return $casts;
                }
            }
            PHP],
        ['doubt at app/Models/Post.php:12: Cannot read what App\Models\Post::casts() returns: Nexus reads a method whose only return, at its end, gives an array, parent::casts() or array_merge() of those.'],
    ],
    'an array key the source does not spell out' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected function casts(): array
                {
                    return [strtolower('VIEWS') => 'integer'];
                }
            }
            PHP],
        ['doubt at app/Models/Post.php:12: Cannot read what App\Models\Post::casts() returns: Nexus reads a method whose only return, at its end, gives an array, parent::casts() or array_merge() of those.'],
    ],
    'parent::casts() of a parent Nexus cannot read' => [
        [
            'Content' => <<<'PHP'
                abstract class Content extends Model
                {
                    protected function casts(): array
                    {
                        $casts = ['is_draft' => 'boolean'];

                        return $casts;
                    }
                }
                PHP,
            'Post' => <<<'PHP'
                class Post extends Content
                {
                    protected function casts(): array
                    {
                        return [...parent::casts(), 'views' => 'integer'];
                    }
                }
                PHP,
        ],
        ['views: integer', 'doubt at app/Models/Content.php:12: Cannot read what App\Models\Content::casts() returns: Nexus reads a method whose only return, at its end, gives an array, parent::casts() or array_merge() of those.'],
    ],
    '$casts from a constant of another class' => [
        [
            'Defaults' => <<<'PHP'
                final class Defaults
                {
                    public const array POST = ['views' => 'integer'];
                }
                PHP,
            'Post' => <<<'PHP'
                class Post extends Model
                {
                    protected $casts = Defaults::POST;
                }
                PHP,
        ],
        ['doubt at app/Models/Post.php:12: Cannot read the $casts of App\Models\Post: Nexus reads an array.'],
    ],
    'mergeCasts() of something else' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                public function withExtraCasts(): void
                {
                    $this->mergeCasts(array_fill_keys(['views'], 'integer'));
                }
            }
            PHP],
        ['doubt at app/Models/Post.php:14: Cannot read the casts App\Models\Post::withExtraCasts() merges: Nexus reads an array.'],
    ],
    'a write to $this->casts' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                public function useStringViews(): void
                {
                    $this->casts['views'] = 'string';
                }
            }
            PHP],
        ['doubt at app/Models/Post.php:14: App\Models\Post::useStringViews() writes the casts property of a model, which Nexus does not follow.'],
    ],
    'a write to the casts of a model in a model event' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected static function booted(): void
                {
                    static::retrieved(function (Post $post) {
                        $post->casts['views'] = 'string';
                    });
                }
            }
            PHP],
        ['doubt at app/Models/Post.php:15: App\Models\Post::booted() writes the casts property of a model, which Nexus does not follow.'],
    ],
    'a cast unset' => [
        ['Post' => <<<'PHP'
            class Post extends Model
            {
                protected $casts = ['views' => 'integer'];

                public function useRawViews(): void
                {
                    unset($this->casts['views']);
                }
            }
            PHP],
        ['views: integer', 'doubt at app/Models/Post.php:16: App\Models\Post::useRawViews() writes the casts property of a model, which Nexus does not follow.'],
    ],
]);
