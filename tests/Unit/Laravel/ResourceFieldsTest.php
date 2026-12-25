<?php

declare(strict_types=1);

use Nexus\Laravel\ObjectValue;
use Nexus\Php\ClassIndex;
use Nexus\Project\Project;

it('reads the fields of the JSON a resource gives', function (array $sources, array $expected): void {
    expect(describeFields(readResourceFields($sources)))->toBe($expected);
})->with('resource fields');

it('reads a variable only where the code sees what it was set to', function (): void {
    $object = readResourceFields(['PostResource' => <<<'PHP'
        class PostResource extends \Illuminate\Http\Resources\Json\JsonResource
        {
            public function toArray(\Illuminate\Http\Request $request): array
            {
                $author = $this->is_admin ? $this->author : null;
                $loaded = $this->whenLoaded('author');
                $data = ['key' => $author->getKey()];
                $label = 'post';
                $data['label'] = $label;
                $data['loaded'] = $loaded->title;
                $data['unseen'] = $this->when($this->is_admin, function () { return $author; });
                $data['hidden'] = $this->whenHas('title', fn ($author) => $author);
                $data['unset'] = $this->when($this->is_admin, fn (?string $author = null) => $author);
                $post = $this->resource;
                $data['unseen_title'] = $this->when($this->is_admin, function () { return $post->title; });

                return $data;
            }
        }
        PHP]);

    // A method called on null throws, a property of the MissingValue whenLoaded() gives is null, and a closure sees only what it imports, but its parameters, what the resource wraps included.
    expect(describeFields($object))->toBe([
        'key: attribute author->getKey() at app/Models/PostResource.php:16',
        'label: unknown at app/Models/PostResource.php:18',
        'loaded: attribute author->title | null at app/Models/PostResource.php:19',
        'unseen?: unknown at app/Models/PostResource.php:20',
        'hidden?: attribute title at app/Models/PostResource.php:21',
        'unset?: unknown at app/Models/PostResource.php:22',
        'unseen_title?: unknown at app/Models/PostResource.php:24',
    ]);
});

it('tells when it cannot find the resource', function (): void {
    $object = withModelClasses([], static fn(Project $project, ClassIndex $classes): ObjectValue => services()->resourceFields()->of($project, $classes, 'App\Models\Missing'));

    expect(describeFields($object))->toBe(['doubt: Cannot read App\Models\Missing, whose toArray() gives its JSON.']);
});
