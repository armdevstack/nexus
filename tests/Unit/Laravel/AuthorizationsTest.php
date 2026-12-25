<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Access\Gate;
use Nexus\Diagnostics\Diagnostics;
use Nexus\Laravel\Authorizations;

/**
 * Where the update() of App\Http\Controllers\PostController, with the body given, asks whether
 * the user may, in a project that also has a service that asks, a form request that asks and
 * one that lets everyone through.
 */
function authorizationIn(string $signature, string $body): ?string
{
    $root = temporaryProject([
        'app/Http/Controllers/PostController.php' => "<?php\n\nnamespace App\\Http\\Controllers;\n\nuse App\\Http\\Requests\\OpenRequest;\nuse App\\Http\\Requests\\UpdatePostRequest;\nuse App\\Services\\Guard;\n"
            . "use Illuminate\\Http\\Request;\nuse Illuminate\\Support\\Facades\\Auth;\nuse Illuminate\\Support\\Facades\\Gate;\n\nclass PostController\n{\n    public function update({$signature})\n    {\n{$body}\n    }\n}\n",
        'app/Services/Guard.php' => "<?php\n\nnamespace App\\Services;\n\nclass Guard\n{\n    public function check(\$user, \$post): void\n    {\n        abort_unless(\$user->can('update', \$post), 403);\n    }\n}\n",
        'app/Http/Requests/UpdatePostRequest.php' => "<?php\n\nnamespace App\\Http\\Requests;\n\nuse Illuminate\\Foundation\\Http\\FormRequest;\n\nclass UpdatePostRequest extends FormRequest\n{\n"
            . "    public function authorize(): bool\n    {\n        return \$this->user()->isAdmin();\n    }\n}\n",
        'app/Http/Requests/OpenRequest.php' => "<?php\n\nnamespace App\\Http\\Requests;\n\nuse Illuminate\\Foundation\\Http\\FormRequest;\n\nclass OpenRequest extends FormRequest\n{\n"
            . "    public function authorize(): bool\n    {\n        return true;\n    }\n}\n",
    ]);

    try {
        $project = services()->projectLoader()->load($root);
        $classes = services()->classIndexer()->index($project, new Diagnostics()->scope('classes'));
        $location = services()->authorizations()->in($project, $classes, callGraph($project, $classes)->reach('App\Http\Controllers\PostController', 'update'));

        return $location === null ? null : (string) $location;
    } finally {
        removeDirectory($root);
    }
}

it('finds where the code of an action asks whether the user may', function (string $signature, string $body, string $location): void {
    expect(authorizationIn($signature, $body))->toBe($location);
})->with([
    'authorize() of the controller' => ['$post', "        \$this->authorize('update', \$post);", 'app/Http/Controllers/PostController.php:16'],
    'authorizeForUser()' => ['$post', "        \$post->touch();\n        \$this->authorizeForUser(\$post->owner, 'update', \$post);", 'app/Http/Controllers/PostController.php:17'],
    'the gate' => ['$post', "        if (Gate::denies('update', \$post)) {\n            abort(403);\n        }", 'app/Http/Controllers/PostController.php:16'],
    'the gate by its alias' => ['$post', "        \\Gate::authorize('update', \$post);", 'app/Http/Controllers/PostController.php:16'],
    'the gate for another user' => ['$post', "        Gate::forUser(\$post->owner)->allows('update', \$post);", 'app/Http/Controllers/PostController.php:16'],
    'can() of the user of the request' => ['Request $request, $post', "        abort_if(\$request->user()->cannot('update', \$post), 403);", 'app/Http/Controllers/PostController.php:16'],
    'a class the action calls' => ['Guard $guard, $post', '        $guard->check(auth()->user(), $post);', 'app/Services/Guard.php:9'],
    'a form request that asks' => ['UpdatePostRequest $request', '        return $request->validated();', 'app/Http/Requests/UpdatePostRequest.php:9'],
    'a form request before a call in the body' => ['UpdatePostRequest $request, $post', "        \$this->authorize('update', \$post);", 'app/Http/Requests/UpdatePostRequest.php:9'],
]);

it('finds none where the code asks nothing of the kind', function (string $signature, string $body): void {
    expect(authorizationIn($signature, $body))->toBeNull();
})->with([
    'no call' => ['$post', '        return $post;'],
    'authentication, which is no authorization' => ['$post', "        if (! Auth::check()) {\n            abort(401);\n        }"],
    'a check that is not the gate\'s' => ['$post', "        \\Illuminate\\Support\\Facades\\Hash::check('a', 'b');\n        \$this->validate(request(), []);"],
    'a form request that lets everyone through' => ['OpenRequest $request', '        return $request->validated();'],
    'a plain request' => ['Request $request', '        return $request->all();'],
]);

it('counts as authorization only names Laravel gives the gate and a user', function (): void {
    $constants = new ReflectionClass(Authorizations::class)->getConstants();

    expect(array_values(array_diff(['authorize', 'allows', 'denies', 'check', 'any', 'inspect'], $constants['GATE_METHODS'])))->toBe([])
        ->and(array_filter(['authorize', 'allows', 'denies', 'check', 'any', 'inspect'], static fn(string $method): bool => ! method_exists(Gate::class, $method)))->toBe([])
        ->and(method_exists(Authorizable::class, 'can'))->toBeTrue()
        ->and($constants['METHODS'])->toContain('can', 'cannot', 'authorize');
});
