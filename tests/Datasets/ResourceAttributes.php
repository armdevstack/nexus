<?php

declare(strict_types=1);

/*
 * API resources under app/Models, each written without its opening tag, namespace and
 * imports, next to a model Post, with the attributes Nexus reads App\Models\PostResource
 * taking from what it wraps, each with the class whose code reads it and the line, or why
 * Nexus cannot tell. The unit test of Laravel\ResourceAttributes checks the answers;
 * tests/Conformance gives every resource Nexus reads an object that records what it is asked
 * for, and requires the same attributes.
 */
dataset('resource attributes', [
    'reads of the resource and of what it wraps' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'title' => $this->title,
                        'summary' => $this->resource->summary,
                        'status' => $this['status'],
                        'abstract' => $this->resource['abstract'],
                        'state' => $this->resource?->state,
                    ];
                }
            }
            PHP],
        [
            'title by App\Models\PostResource at app/Models/PostResource.php:15',
            'summary by App\Models\PostResource at app/Models/PostResource.php:16',
            'status by App\Models\PostResource at app/Models/PostResource.php:17',
            'abstract by App\Models\PostResource at app/Models/PostResource.php:18',
            'state by App\Models\PostResource at app/Models/PostResource.php:19',
        ],
    ],
    'properties of the resource itself' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public string $format = 'short';

                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'format' => $this->format,
                        'extra' => $this->additional,
                        'meta' => $this->with,
                        'title' => $this->title,
                    ];
                }
            }
            PHP],
        ['title by App\Models\PostResource at app/Models/PostResource.php:20'],
    ],
    'a write to what it wraps, which is no read' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    $this->resource->status = 'shown';

                    return ['title' => $this->title];
                }
            }
            PHP],
        ['title by App\Models\PostResource at app/Models/PostResource.php:16'],
    ],
    'a promoted property of the resource itself' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function __construct($resource, private bool $full = false)
                {
                    parent::__construct($resource);
                }

                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return ['full' => $this->full, 'title' => $this->title];
                }
            }
            PHP],
        ['title by App\Models\PostResource at app/Models/PostResource.php:19'],
    ],
    'reads in a closure' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return [
                        'summary' => $this->when(true, fn () => $this->summary),
                    ];
                }
            }
            PHP],
        ['summary by App\Models\PostResource at app/Models/PostResource.php:15'],
    ],
    'reads of a parent and a trait of the project' => [
        [
            'PostResource' => <<<'PHP'
                class PostResource extends BaseResource
                {
                    use HasTitle;

                    public function toArray(\Illuminate\Http\Request $request): array
                    {
                        return [...$this->common(), 'title' => $this->titleField()];
                    }
                }
                PHP,
            'BaseResource' => <<<'PHP'
                abstract class BaseResource extends \Illuminate\Http\Resources\Json\JsonResource
                {
                    protected function common(): array
                    {
                        return ['id' => $this->id];
                    }
                }
                PHP,
            'HasTitle' => <<<'PHP'
                trait HasTitle
                {
                    protected function titleField(): ?string
                    {
                        return $this->title;
                    }
                }
                PHP,
        ],
        ['title by App\Models\HasTitle at app/Models/HasTitle.php:14', 'id by App\Models\BaseResource at app/Models/BaseResource.php:14'],
    ],
    'reads through a variable that holds what it wraps' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    /** @var Post $post */
                    $post = $this->resource;
                    $other = $this->resource;
                    $other = new \stdClass();
                    $other->name = 'Other';
                    $post->status = 'shown';

                    return [
                        'title' => $post->title,
                        'summary' => $post['summary'],
                        'state' => $post?->state,
                        'name' => $other->name,
                    ];
                }
            }
            PHP],
        [
            'title by App\Models\PostResource at app/Models/PostResource.php:22',
            'summary by App\Models\PostResource at app/Models/PostResource.php:23',
            'state by App\Models\PostResource at app/Models/PostResource.php:24',
        ],
    ],
    'reads of other objects' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function toArray(\Illuminate\Http\Request $request): array
                {
                    $author = new \stdClass();
                    $author->name = 'An author';

                    return ['author' => $author->name];
                }
            }
            PHP],
        [],
    ],
    'a resource that passes reads on its own way' => [
        ['PostResource' => <<<'PHP'
            class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
            {
                public function __get($key)
                {
                    return parent::__get(\Illuminate\Support\Str::snake($key));
                }

                public function toArray(\Illuminate\Http\Request $request): array
                {
                    return ['title' => $this->title];
                }
            }
            PHP],
        'doubt at app/Models/PostResource.php:12: App\Models\PostResource::__get() decides what the resource reads from what it wraps, which Nexus does not follow.',
    ],
]);
