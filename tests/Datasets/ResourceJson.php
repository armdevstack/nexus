<?php

declare(strict_types=1);

/**
 * The resources of the contract cases, as modelFiles() takes them, around the models of
 * {@see ATTRIBUTE_JSON_MODELS}: a PostResource that reads attributes of each kind, nests a
 * resource of its author and a collection of its comments, gives fields of its own, and
 * reads a member of a date, of a case of an enum, of its author and of the collection of its
 * comments, and lists its comments give through collection methods; and a NoteResource
 * whose every field may be missing, which a post without them writes as `[]`.
 */
const RESOURCE_JSON_RESOURCES = [
    'UserResource' => "/**\n * @mixin User\n */\nclass UserResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
        . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return ['id' => \$this->id, 'name' => \$this->name];\n    }\n}",
    'CommentResource' => "/**\n * @mixin Comment\n */\nclass CommentResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
        . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return ['id' => \$this->id];\n    }\n}",
    'PostResource' => "/**\n * @mixin Post\n */\nclass PostResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
        . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return [\n"
        . "            'id' => \$this->id,\n"
        . "            'title' => \$this->title,\n"
        . "            'summary' => \$this->summary,\n"
        . "            'price' => \$this->price,\n"
        . "            'status' => \$this->status,\n"
        . "            'published' => \$this->published,\n"
        . "            'headline' => \$this->headline,\n"
        . "            'created' => \$this->created_at,\n"
        . "            'author' => new UserResource(\$this->author),\n"
        . "            'comments' => CommentResource::collection(\$this->comments),\n"
        . "            'teaser' => \$this->summary ?? 'none',\n"
        . "            'flag' => \$this->when(\$this->published, true),\n"
        . "            'kind' => 'post',\n"
        . "            'created_on' => \$this->created_at?->toDateString(),\n"
        . "            'status_value' => \$this->status?->value,\n"
        . "            'author_name' => \$this->author?->name,\n"
        . "            'comment_count' => \$this->comments->count(),\n"
        . "            'has_comments' => \$this->comments->isNotEmpty(),\n"
        . "            'no_comments' => \$this->comments->isEmpty(),\n"
        . "            'has_first' => \$this->comments->contains('id', 1),\n"
        . "            'comment_ids' => \$this->comments->pluck('id'),\n"
        . "            'comment_items' => \$this->comments->map(fn (\$comment) => ['id' => \$comment->id, 'post_id' => \$comment->post_id]),\n"
        . "            'sorted_ids' => \$this->comments->sortByDesc('id')->map(fn (\$comment) => \$comment->id)->values(),\n"
        . "        ];\n    }\n}",
    'NoteResource' => "/**\n * @mixin Post\n */\nclass NoteResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
        . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n"
        . "        return ['summary' => \$this->whenNotNull(\$this->summary), 'flag' => \$this->when(\$this->published, true)];\n    }\n}",
];

/**
 * A resource of the contract cases, as modelFiles() takes it, tied to no model, so that Nexus
 * cannot tell the JSON of what it reads.
 */
const RESOURCE_JSON_UNTIED = [
    'TagResource' => "class TagResource extends \\Illuminate\\Http\\Resources\\Json\\JsonResource\n{\n"
        . "    public function toArray(\\Illuminate\\Http\\Request \$request): array\n    {\n        return ['name' => \$this->name, 'kind' => 'tag'];\n    }\n}",
];
