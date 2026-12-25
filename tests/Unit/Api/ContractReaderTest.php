<?php

declare(strict_types=1);

use Nexus\Analysis\AnalysisResult;
use Nexus\Api\TypedValue;
use Nexus\Diagnostics\Doubt;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;

it('types each field of each resource by the models it wraps', function (): void {
    $fields = array_map(
        static fn(TypedValue $json): array => $json->value instanceof ObjectValue ? array_map(static fn(ResourceField $field): string => $field->key(), $json->value->fields) : [],
        readApiContract()->resources,
    );

    expect($fields)->toBe([
        'App\Models\CommentResource' => ['id: integer'],
        'App\Models\NoteResource' => ['summary?: string', 'flag?: boolean'],
        'App\Models\PostResource' => [
            'id: integer',
            'title: string',
            'summary: string | null',
            'price: number | null',
            'status: string | null',
            'published: boolean',
            'headline: string',
            'created: string | null',
            'author: resource App\Models\UserResource of {...} | null',
            'comments: resources App\Models\CommentResource of list of {...}',
            'teaser: string',
            'flag?: boolean',
            'kind: string',
            'created_on: string | null',
            'status_value: string | null',
            'author_name: string | null',
            'comment_count: integer',
            'has_comments: boolean',
            'no_comments: boolean',
            'has_first: boolean',
            'comment_ids: list of integer',
            'comment_items: list of {id: integer, post_id: integer}',
            'sorted_ids: list of integer',
        ],
        'App\Models\UserResource' => ['id: integer', 'name: string'],
    ]);
});

it('types the fields of a resource by each model it may wrap', function (string $resource, string $mixins, string $toArray, array $fields, array $doubts): void {
    $source = "/**\n{$mixins} */\nclass {$resource} extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
        . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return [{$toArray}];\n    }\n}";
    $json = withAnalysis(
        ATTRIBUTE_JSON_SCHEMA,
        [...ATTRIBUTE_JSON_MODELS, ...RESOURCE_JSON_RESOURCES, $resource => $source],
        static fn(AnalysisResult $analysis): ?TypedValue => services()->contractReader()->read($analysis)->resources["App\\Models\\{$resource}"] ?? null,
        ['config/database.php' => ATTRIBUTE_JSON_CONFIG],
    );

    expect([
        $json?->value instanceof ObjectValue ? array_map(static fn(ResourceField $field): string => $field->key(), $json->value->fields) : [],
        array_map(static fn(Doubt $doubt): string => $doubt->reason, $json->doubts ?? []),
    ])->toBe([$fields, $doubts]);
})->with([
    'a resource that wraps no model Nexus knows' => [
        'TagResource',
        '',
        "'name' => \$this->name, 'kind' => 'tag'",
        ['name: unknown', 'kind: string'],
        ['Nexus does not know the model App\Models\TagResource wraps, so it cannot tell the JSON of its attributes.'],
    ],
    'a resource that wraps either of two models' => [
        'NamedResource',
        " * @mixin Post\n * @mixin User\n",
        "'title' => \$this->title, 'id' => \$this->id",
        ['title: string | null', 'id: integer'],
        [],
    ],
    'a nested resource whenNotNull() gives' => [
        'AuthoredResource',
        " * @mixin Post\n",
        "'author' => \$this->whenNotNull(new UserResource(\$this->author))",
        ['author?: resource App\Models\UserResource of {...}'],
        [],
    ],    'the members of a date and of a case of an enum, null where ?-> or a property reads them of null' => [
        'DatedResource',
        " * @mixin Post\n",
        "'iso' => \$this->created_at?->toIso8601String(), 'day' => \$this->created_at->format('Y-m-d'), 'year' => \$this->created_at?->year, "
            . "'hour' => \$this->created_at->hour, 'deleted' => \$this->deleted_at?->unix(), 'status' => \$this->status?->value, 'case' => \$this->status?->name, "
            . "'shown' => \$this->status?->value ?? 'none'",
        ['iso: string | null', 'day: string', 'year: integer | null', 'hour: integer | null', 'deleted: integer | null', 'status: string | null', 'case: string | null', 'shown: string'],
        [],
    ],
    'a property of a relation to one model, as the related model types it, or null' => [
        'AuthorNameResource',
        " * @mixin Post\n",
        "'author' => \$this->author?->name, 'author_id' => \$this->author->id",
        ['author: string | null', 'author_id: integer | null'],
        [],
    ],
    'lists of the models a relation to many loads, whose fields stay untold as the relation\'s do, and chains Nexus cannot tell, each with why' => [
        'ChainedResource',
        " * @mixin Post\n",
        "'models' => \$this->comments->map(fn (\$comment) => \$comment), 'names' => \$this->author->pluck('name'), 'letters' => \$this->title->map(fn (\$letter) => \$letter)",
        ['models: list of {...}', 'names: unknown', 'letters: unknown'],
        [
            'The relation author of App\Models\Post loads one model, not a collection, so Nexus cannot tell the JSON collection methods give of it.',
            'title is no relation of App\Models\Post Nexus reads, so it cannot tell the JSON of the models it loads.',
        ],
    ],
    'methods of a disk' => [
        'FileResource',
        " * @mixin Post\n",
        "'url' => \\Illuminate\\Support\\Facades\\Storage::disk('public')->url(\$this->title), 'size' => \\Storage::size(\$this->title), 'text' => \$this->title ? \\Storage::get(\$this->title) : null, 'files' => \\Storage::files(\$this->title)",
        ['url: string', 'size: integer', 'text: string | null', 'files: unknown'],
        [],
    ],
    'dates the code makes' => [
        'DatedResource',
        " * @mixin Post\n",
        "'read_at' => now(), 'day' => \$this->title ? \\Illuminate\\Support\\Carbon::parse(\$this->title)->toDateString() : null, 'year' => now()->year, 'next' => now()->addDay()",
        ['read_at: string', 'day: string | null', 'year: integer', 'next: unknown'],
        [],
    ],
    'members Nexus cannot tell, each with why' => [
        'OpaqueResource',
        " * @mixin Post\n",
        "'tomorrow' => \$this->created_at->addDay(), 'length' => \$this->headline->length, 'first' => \$this->comments->first(), 'kind' => \$this->title->kind",
        ['tomorrow: unknown', 'length: unknown', 'first: unknown', 'kind: unknown'],
        [
            'Nexus cannot tell the JSON addDay gives of the attribute created_at of App\Models\Post.',
            'Nexus cannot tell the JSON length gives of the attribute headline of App\Models\Post.',
            'Nexus cannot tell the JSON first gives of the attribute comments of App\Models\Post.',
            'Nexus cannot tell the JSON kind gives of the attribute title of App\Models\Post.',
        ],
    ],
]);
