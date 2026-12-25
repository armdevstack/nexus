<?php

declare(strict_types=1);

/*
 * API resources under app/Models, each written without its opening tag, namespace and
 * imports, with the fields Nexus reads in the JSON of App\Models\PostResource, each as
 * "name: value at line", "name?" for one the JSON may lack, and why Nexus cannot tell them
 * all. The unit test of Laravel\ResourceFields checks the answers; tests/Conformance resolves
 * each resource through the installed JsonResource, wrapping a bare post and a post that has
 * every attribute and relation of FULL_POST, and requires each field Nexus says is always
 * there in both, each it says is optional missing from one, no field it does not name, and a
 * scalar of the type it tells. The cases read the post only through FULL_POST's names.
 */

const NESTED_RESOURCES = [
    'UserResource' => <<<'PHP'
        class UserResource extends \Illuminate\Http\Resources\Json\JsonResource
        {
            public function toArray(\Illuminate\Http\Request $request): array
            {
                return ['name' => $this->title];
            }
        }
        PHP,
    'CommentResource' => <<<'PHP'
        class CommentResource extends \Illuminate\Http\Resources\Json\JsonResource
        {
            public function toArray(\Illuminate\Http\Request $request): array
            {
                return ['body' => $this->summary];
            }
        }
        PHP,
];

dataset('resource fields', [
    'attributes, literals, casts and operators' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'id' => $this->id,
                        'title' => $this->resource->title,
                        'summary' => $this['summary'],
                        'kind' => 'post',
                        'votes' => (int) $this->votes,
                        'score' => $this->votes * 2,
                        'is_admin' => (bool) $this->is_admin,
                        'label' => "#{$this->id}",
                        'shown' => ! $this->is_hidden,
                        'rank' => 1.5,
                        'none' => null,
                        'upper' => strtoupper((string) $this->title),
                        'type' => Post::class,
                    ];
                }
            }
            PHP],
        [
            'id: attribute id at app/Models/PostResource.php:15',
            'title: attribute title at app/Models/PostResource.php:16',
            'summary: attribute summary at app/Models/PostResource.php:17',
            'kind: string at app/Models/PostResource.php:18',
            'votes: integer at app/Models/PostResource.php:19',
            'score: number at app/Models/PostResource.php:20',
            'is_admin: boolean at app/Models/PostResource.php:21',
            'label: string at app/Models/PostResource.php:22',
            'shown: boolean at app/Models/PostResource.php:23',
            'rank: number at app/Models/PostResource.php:24',
            'none: null at app/Models/PostResource.php:25',
            'upper: string at app/Models/PostResource.php:26',
            'type: string at app/Models/PostResource.php:27',
        ],
    ],
    'the conditional methods, which leave a field out unless given a default' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'note' => $this->when($this->is_admin, 'secret'),
                        'mode' => $this->when($this->is_admin, 'admin', 'guest'),
                        'lazy' => $this->when($this->is_admin, fn () => $this->title),
                        'given' => $this->when($this->is_admin, $this->title, new \Illuminate\Http\Resources\MissingValue()),
                        'public' => $this->unless($this->is_admin, true),
                        'summary' => $this->whenHas('summary'),
                        'heading' => $this->whenHas('title', fn ($title) => $title),
                        'nothing' => $this->whenNull($this->summary),
                        'something' => $this->whenNotNull($this->summary),
                        'excerpt' => $this->whenAppended('excerpt'),
                        'author' => $this->whenLoaded('author'),
                        'writer' => $this->whenLoaded('author', fn ($author) => new UserResource($author)),
                        'comments_count' => $this->whenCounted('comments'),
                        'votes_sum' => $this->whenAggregated('comments', 'votes', 'sum'),
                        'has_comments' => $this->whenExistsLoaded('comments'),
                        'tagged' => $this->whenPivotLoaded('post_tag', fn () => true),
                    ];
                }
            }
            PHP, ...NESTED_RESOURCES],
        [
            'note?: string at app/Models/PostResource.php:15',
            'mode: string at app/Models/PostResource.php:16',
            'lazy?: attribute title at app/Models/PostResource.php:17',
            'given?: attribute title at app/Models/PostResource.php:18',
            'public?: boolean at app/Models/PostResource.php:19',
            'summary?: attribute summary at app/Models/PostResource.php:20',
            'heading?: attribute title at app/Models/PostResource.php:21',
            'nothing?: null at app/Models/PostResource.php:22',
            'something?: non-null attribute summary at app/Models/PostResource.php:23',
            'excerpt?: attribute excerpt at app/Models/PostResource.php:24',
            'author?: attribute author at app/Models/PostResource.php:25',
            'writer?: resource App\Models\UserResource of attribute author | null at app/Models/PostResource.php:26',
            'comments_count?: integer at app/Models/PostResource.php:27',
            'votes_sum?: unknown at app/Models/PostResource.php:28',
            'has_comments?: boolean at app/Models/PostResource.php:29',
            'tagged?: boolean at app/Models/PostResource.php:30',
        ],
    ],
    'the merge methods' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'id' => $this->id,
                        $this->merge(['title' => $this->title]),
                        $this->mergeWhen($this->is_admin, ['note' => 'secret', 'level' => 3]),
                        $this->mergeUnless($this->is_admin, fn () => ['guest' => true]),
                        $this->mergeWhen($this->is_admin, ['mode' => 'admin'], ['mode' => 'guest']),
                        $this->attributes(['summary', 'votes']),
                    ];
                }
            }
            PHP],
        [
            'id: attribute id at app/Models/PostResource.php:15',
            'title: attribute title at app/Models/PostResource.php:16',
            'note?: string at app/Models/PostResource.php:17',
            'level?: integer at app/Models/PostResource.php:17',
            'guest?: boolean at app/Models/PostResource.php:18',
            'mode: string at app/Models/PostResource.php:19',
            'summary?: attribute summary at app/Models/PostResource.php:20',
            'votes?: attribute votes at app/Models/PostResource.php:20',
        ],
    ],
    'fields of one name, as filter() merges them' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'title' => $this->title,
                        $this->mergeWhen($this->is_admin, ['title' => 'Admin', 'note' => 'secret']),
                        'status' => $this->when($this->is_admin, 'admin'),
                        $this->merge(['status' => 3]),
                        $this->mergeWhen($this->is_admin, ['level' => 'high']),
                        'level' => 1,
                        'id' => 1,
                        'id' => $this->id,
                    ];
                }
            }
            PHP],
        [
            'title: attribute title at app/Models/PostResource.php:15',
            'note?: string at app/Models/PostResource.php:16',
            'status?: string at app/Models/PostResource.php:17',
            'level: string | integer at app/Models/PostResource.php:19',
            'id: attribute id at app/Models/PostResource.php:22',
        ],
    ],
    'resources the fields hold' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'author' => new UserResource($this->whenLoaded('author')),
                        'editor' => UserResource::make($this->author),
                        'comments' => CommentResource::collection($this->whenLoaded('comments')),
                        'writer' => $this->author?->toResource(UserResource::class),
                        'replies' => $this->comments?->toResourceCollection(CommentResource::class),
                        'post' => new Post(),
                    ];
                }
            }
            PHP, ...NESTED_RESOURCES],
        [
            'author?: resource App\Models\UserResource of attribute author at app/Models/PostResource.php:15',
            'editor: resource App\Models\UserResource of attribute author at app/Models/PostResource.php:16',
            'comments?: resources App\Models\CommentResource of attribute comments at app/Models/PostResource.php:17',
            'writer: resource App\Models\UserResource of attribute author at app/Models/PostResource.php:18',
            'replies: resources App\Models\CommentResource of attribute comments at app/Models/PostResource.php:19',
            'post: unknown at app/Models/PostResource.php:20',
        ],
    ],
    'arrays the fields hold' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'meta' => [
                            'votes' => $this->votes,
                            'note' => $this->when($this->is_admin, 'secret'),
                            $this->mergeWhen($this->is_admin, ['level' => 3]),
                        ],
                        'tags' => ['news', 'tech'],
                        'links' => [],
                    ];
                }
            }
            PHP],
        [
            'meta: {votes: attribute votes, note?: string, level?: integer} at app/Models/PostResource.php:15',
            'tags: list of string at app/Models/PostResource.php:20',
            'links: list of unknown at app/Models/PostResource.php:21',
        ],
    ],
    'values a condition picks' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'state' => $this->is_admin ? 'admin' : null,
                        'count' => $this->votes ?? 0,
                        'name' => $this->title ?: 'Untitled',
                        'size' => match (true) {
                            $this->votes > 10 => 'big',
                            default => 1,
                        },
                        'maybe' => $this->is_admin ? $this->whenNull($this->summary) : 'none',
                    ];
                }
            }
            PHP],
        [
            'state: string | null at app/Models/PostResource.php:15',
            'count: non-null attribute votes | integer at app/Models/PostResource.php:16',
            'name: non-null attribute title | string at app/Models/PostResource.php:17',
            'size: string | integer at app/Models/PostResource.php:18',
            'maybe?: null | string at app/Models/PostResource.php:22',
        ],
    ],
    'an array built in a variable, step by step' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    $data = [
                        'id' => $this->id,
                        'status' => null,
                    ];

                    if ($this->is_admin) {
                        $data['status'] = 'admin';
                        $data['level'] = 3;
                    }

                    $data['title'] = $this->title;

                    return $data;
                }
            }
            PHP],
        [
            'id: attribute id at app/Models/PostResource.php:15',
            'status: null | string at app/Models/PostResource.php:16',
            'level?: integer at app/Models/PostResource.php:21',
            'title: attribute title at app/Models/PostResource.php:24',
        ],
    ],
    'variables set before the array, once, and members of what they hold' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    $author = $this->relationLoaded('author') ? $this->author : null;
                    $loaded = $this->whenLoaded('author');
                    $label = "#{$this->id}";
                    $heading = $this->title;
                    $votes = 0;

                    if ($this->is_admin) {
                        $votes = $this->votes;
                    }

                    return [
                        'label' => $label,
                        'heading' => $heading,
                        'writer' => $this->relationLoaded('author') ? [
                            'title' => $author->title,
                        ] : null,
                        'author' => $loaded,
                        'author_title' => $author?->title,
                        'votes' => $votes,
                        'lazy' => $this->when($this->is_admin, fn () => $heading),
                        'shown' => $this->when($this->is_admin, function () use ($label) {
                            return $label;
                        }),
                        'writer_title' => $this->whenLoaded('author', fn ($writer) => $writer->title),
                    ];
                }
            }
            PHP],
        [
            'label: string at app/Models/PostResource.php:25',
            'heading: attribute title at app/Models/PostResource.php:26',
            'writer: {title: attribute author->title | null} | null at app/Models/PostResource.php:27',
            'author?: attribute author at app/Models/PostResource.php:30',
            'author_title: attribute author?->title | null at app/Models/PostResource.php:31',
            'votes: unknown at app/Models/PostResource.php:32',
            'lazy?: attribute title at app/Models/PostResource.php:33',
            'shown?: string at app/Models/PostResource.php:34',
            'writer_title?: attribute author->title | null at app/Models/PostResource.php:37',
        ],
    ],
    'a variable that holds what the resource wraps' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    /** @var Post $post */
                    $post = $this->resource;

                    return [
                        'title' => $post->title,
                        'summary' => $post['summary'],
                        'heading' => $post?->title,
                        'writer' => $post->author?->title,
                        'post' => $post,
                    ];
                }
            }
            PHP],
        [
            'title: attribute title at app/Models/PostResource.php:18',
            'summary: attribute summary at app/Models/PostResource.php:19',
            'heading: attribute title at app/Models/PostResource.php:20',
            'writer: attribute author?->title at app/Models/PostResource.php:21',
            'post: unknown at app/Models/PostResource.php:22',
        ],
    ],
    'functions of PHP, and those Nexus cannot tell' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'price' => number_format((float) $this->votes, 2, '.', ''),
                        'length' => \mb_strlen((string) $this->title),
                        'rounded' => round((float) $this->votes, 1),
                        'listed' => in_array($this->title, ['a'], true),
                        'position' => strpos((string) $this->title, 'zzz'),
                        'environment' => getenv('NEXUS_NO_SUCH_VARIABLE'),
                        'replaced' => preg_replace('/a/', 'b', (string) $this->title),
                        'words' => explode(' ', (string) $this->title),
                        'helper' => class_basename($this->resource),
                        'summary' => $this->when($this->is_admin, fn () => ucfirst((string) $this->summary)),
                    ];
                }
            }
            PHP],
        [
            'price: string at app/Models/PostResource.php:15',
            'length: integer at app/Models/PostResource.php:16',
            'rounded: number at app/Models/PostResource.php:17',
            'listed: boolean at app/Models/PostResource.php:18',
            'position: integer | boolean at app/Models/PostResource.php:19',
            'environment: unknown at app/Models/PostResource.php:20',
            'replaced: unknown at app/Models/PostResource.php:21',
            'words: unknown at app/Models/PostResource.php:22',
            'helper: unknown at app/Models/PostResource.php:23',
            'summary?: string at app/Models/PostResource.php:24',
        ],
    ],
    'methods the resource declares' => [
        [
            'PostResource' => <<<'PHP'
                class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
                {
                    use Summarizes;

                    public function toArray(\Illuminate\Http\Request $request): array
                    {
                        return [
                            'label' => $this->label(),
                            'rank' => $this->rank(),
                            'writer' => $this->writer(),
                            'flags' => $this->flags(),
                            'slug' => self::slug('a post'),
                            'maybe' => $this->maybe(),
                            'tree' => $this->tree(1),
                            'lazy' => $this->lazy(),
                            'from_trait' => $this->summarized(),
                            'letters' => iterator_to_array($this->letters()),
                            'given' => $this->given($this->title),
                            'words' => $this->words(),
                        ];
                    }

                    private function label(): string
                    {
                        return $this->title ?? 'Untitled';
                    }

                    private function rank(): ?int
                    {
                        return $this->is_admin ? 1 : null;
                    }

                    private function writer(): ?array
                    {
                        if (! $this->relationLoaded('author')) {
                            return null;
                        }

                        $writer = $this->author;

                        return ['title' => $writer->title, 'kind' => 'writer'];
                    }

                    private function flags(): array
                    {
                        $flags = [];

                        foreach (['is_admin', 'is_hidden'] as $flag) {
                            if ($this->resource->getAttribute($flag)) {
                                $flags[] = strtoupper($flag);
                            }
                        }

                        return $flags;
                    }

                    private static function slug($text)
                    {
                        return str_replace(' ', '-', 'post') . $text;
                    }

                    private function maybe()
                    {
                        if ($this->is_admin) {
                            return 'admin';
                        }
                    }

                    private function tree(int $depth): ?array
                    {
                        return $depth === 0 ? null : ['title' => $this->title, 'child' => $this->tree($depth - 1)];
                    }

                    private function lazy()
                    {
                        return $this->when($this->is_admin, fn () => $this->title);
                    }

                    private function letters()
                    {
                        yield 'a';
                    }

                    private function given($title)
                    {
                        return $title;
                    }

                    private function words(): array
                    {
                        $words = explode(' ', (string) $this->title);

                        return $words;
                    }
                }
                PHP,
            'Summarizes' => <<<'PHP'
                trait Summarizes
                {
                    private function summarized()
                    {
                        return $this->summary;
                    }
                }
                PHP,
        ],
        [
            'label: string at app/Models/PostResource.php:17',
            'rank: integer | null at app/Models/PostResource.php:18',
            'writer: null | {title: attribute author->title, kind: string} at app/Models/PostResource.php:19',
            'flags: list of string at app/Models/PostResource.php:20',
            'slug: string at app/Models/PostResource.php:21',
            'maybe: string | null at app/Models/PostResource.php:22',
            'tree: null | {title: attribute title, child: unknown} at app/Models/PostResource.php:23',
            'lazy?: attribute title at app/Models/PostResource.php:24',
            'from_trait: attribute summary at app/Models/PostResource.php:25',
            'letters: unknown at app/Models/PostResource.php:26',
            'given: unknown at app/Models/PostResource.php:27',
            'words: unknown at app/Models/PostResource.php:28',
        ],
    ],
    'properties of a case of an enum' => [
        [
            'PostResource' => <<<'PHP'
                class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
                {
                    public function toArray(\Illuminate\Http\Request $request): array
                    {
                        return [
                            'status' => PostStatus::Draft->value,
                            'label' => PostStatus::Draft->name,
                            'level' => $this->is_admin ? PostLevel::High->value : null,
                            'kind' => PostKind::Note->name,
                            'case' => PostStatus::Draft,
                        ];
                    }
                }
                PHP,
            'PostStatus' => "enum PostStatus: string { case Draft = 'draft'; }",
            'PostLevel' => 'enum PostLevel: int { case High = 3; }',
            'PostKind' => 'enum PostKind { case Note; }',
        ],
        [
            'status: string at app/Models/PostResource.php:15',
            'label: string at app/Models/PostResource.php:16',
            'level: integer | null at app/Models/PostResource.php:17',
            'kind: string at app/Models/PostResource.php:18',
            'case: unknown at app/Models/PostResource.php:19',
        ],
    ],
    'lists a chain of collection methods gives of the models a relation loads' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'summaries' => $this->whenLoaded('comments', fn () => $this->comments->pluck('summary')),
                        'items' => $this->whenLoaded('comments', fn () => $this->comments->map(fn ($comment) => [
                            'summary' => $comment->summary,
                            'title' => $this->title,
                        ])),
                        'listed' => $this->whenLoaded('comments', fn ($comments) => $comments->sortBy('summary')->map(fn ($comment) => $comment->summary)->values()),
                        'arrays' => $this->whenLoaded('comments', fn () => $this->comments->map(fn ($comment) => $comment->summary)->toArray()),
                        'sorted' => $this->whenLoaded('comments', fn () => $this->comments->sortBy('summary')->pluck('summary')),
                        'gapped' => $this->whenLoaded('comments', fn () => $this->comments->filter()->map(fn ($comment) => $comment->summary)),
                        'keyed' => $this->whenLoaded('comments', fn () => $this->comments->pluck('summary', 'id')),
                    ];
                }
            }
            PHP],
        [
            'summaries?: list of attribute comments.*->summary over attribute comments | null at app/Models/PostResource.php:15',
            'items?: list of {summary: attribute comments.*->summary, title: attribute title} over attribute comments | null at app/Models/PostResource.php:16',
            'listed?: list of attribute comments.*->summary over attribute comments | null at app/Models/PostResource.php:20',
            'arrays?: list of attribute comments.*->summary over attribute comments | null at app/Models/PostResource.php:21',
            'sorted?: list of attribute comments.*->summary over attribute comments | null at app/Models/PostResource.php:22',
            'gapped?: unknown at app/Models/PostResource.php:23',
            'keyed?: attribute comments->pluck() | null at app/Models/PostResource.php:24',
        ],
    ],
    'arrays of two returns' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    if ($this->is_hidden) {
                        return ['id' => $this->id];
                    }

                    return ['id' => (string) $this->id, 'title' => $this->title];
                }
            }
            PHP],
        [
            'id: attribute id | string at app/Models/PostResource.php:15',
            'title?: attribute title at app/Models/PostResource.php:18',
        ],
    ],
    'the toArray() of a parent of the project' => [
        [
            'BaseResource' => <<<'PHP'
                abstract class BaseResource extends \Illuminate\Http\Resources\Json\JsonResource
                {
                    public function toArray(\Illuminate\Http\Request $request): array
                    {
                        return ['id' => $this->id];
                    }
                }
                PHP,
            'PostResource' => 'class PostResource extends BaseResource {}',
        ],
        ['id: attribute id at app/Models/BaseResource.php:14'],
    ],
    'a conditional method the resource declares itself' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'note' => $this->when($this->is_admin, 'secret'),
                        $this->merge(['title' => $this->title]),
                    ];
                }

                protected function when($condition, $value, $default = null)
                {
                    return $value;
                }

                protected function merge($value)
                {
                    return 'merged';
                }
            }
            PHP],
        [
            'note: unknown at app/Models/PostResource.php:15',
            'doubt at app/Models/PostResource.php:16: An element without a key, which is no merge, gives the JSON a field named by its position, or makes it a list.',
        ],
    ],
    'an array that starts with what a call gives' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    $data = $this->summary();
                    $data['title'] = $this->title;

                    return $data;
                }

                private function summary(): array
                {
                    return ['id' => $this->id];
                }
            }
            PHP],
        [
            'title: attribute title at app/Models/PostResource.php:15',
            'doubt at app/Models/PostResource.php:14: App\Models\PostResource::toArray() builds the array it returns in a way Nexus does not follow, so the JSON may have other fields.',
        ],
    ],
    'a key Nexus cannot read' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                private const string KIND = 'kind';

                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        self::KIND => 'post',
                        'id' => $this->id,
                    ];
                }
            }
            PHP],
        [
            'id: attribute id at app/Models/PostResource.php:18',
            'doubt at app/Models/PostResource.php:17: A key Nexus cannot read names a field of the JSON.',
        ],
    ],
    'elements spread into the array' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        ...parent::toArray($request),
                        'title' => $this->title,
                    ];
                }
            }
            PHP],
        [
            'title: attribute title at app/Models/PostResource.php:16',
            'doubt at app/Models/PostResource.php:15: The elements spread into the array give the JSON fields Nexus cannot name.',
        ],
    ],
    'an array Nexus cannot follow from the start' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return array_merge(parent::toArray($request), ['title' => $this->title]);
                }
            }
            PHP],
        ['doubt at app/Models/PostResource.php:14: App\Models\PostResource::toArray() builds the array it returns in a way Nexus does not follow, so the JSON may have other fields.'],
    ],
    'a resource that leaves toArray() to JsonResource' => [
        ['PostResource' => 'class PostResource extends \Illuminate\Http\Resources\Json\JsonResource {}'],
        ['doubt at app/Models/PostResource.php:10: App\Models\PostResource leaves toArray() to JsonResource, which gives the array of what it wraps; Nexus does not read it.'],
    ],
    'a resource that gives its array through toAttributes()' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toAttributes(\Illuminate\Http\Request $request): array
                {
                    return ['id' => $this->id];
                }

                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return ['title' => $this->title];
                }
            }
            PHP],
        ['doubt at app/Models/PostResource.php:12: App\Models\PostResource gives its array through toAttributes() in place of toArray(), which Nexus does not follow.'],
    ],
    'a resource that declares $attributes' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public array $attributes = ['kind' => 'post'];

                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return ['title' => $this->title];
                }
            }
            PHP],
        ['doubt at app/Models/PostResource.php:10: App\Models\PostResource declares $attributes, which toAttributes() gives as the array of the resource in place of toArray(); Nexus does not follow it.'],
    ],
    'a collection of resources' => [
        ['PostResource' => 'class PostResource extends \Illuminate\Http\Resources\Json\ResourceCollection {}'],
        ['doubt at app/Models/PostResource.php:10: App\Models\PostResource is a collection of resources, whose JSON Nexus does not read.'],
    ],
    'a JSON:API resource' => [
        ['PostResource' => 'class PostResource extends \Illuminate\Http\Resources\JsonApi\JsonApiResource {}'],
        ['doubt at app/Models/PostResource.php:10: App\Models\PostResource is a JSON:API resource, whose document Nexus does not read.'],
    ],
]);
