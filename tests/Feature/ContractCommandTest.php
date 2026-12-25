<?php

declare(strict_types=1);

use Nexus\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

it('prints the JSON of each field of each resource, and why Nexus cannot tell more', function (): void {
    $tester = runContract();

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(flatten($tester->getDisplay()))
        ->toContain('App\Models\CommentResource -------------------------- ------- --------- Field JSON ------- --------- id integer ------- ---------')
        ->toContain('author resource App\Models\UserResource of {...} | null')
        ->toContain('comments resources App\Models\CommentResource of list of {...}')
        ->toContain('flag? boolean')
        ->toContain('App\Models\TagResource ---------------------- ------- --------- Field JSON ------- --------- name unknown kind string ------- --------- '
            . '* Nexus does not know the model App\Models\TagResource wraps, so it cannot tell the JSON of its attributes.')
        ->toContain('[OK] The JSON of 5 API resources and 30 fields; 1 doubt of what Nexus cannot tell, listed under each resource.');
});

it('prints the contract as JSON', function (): void {
    $tester = runContract(['--format' => 'json']);
    $report = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and(array_keys($report['resources']))->toBe(['App\Models\CommentResource', 'App\Models\NoteResource', 'App\Models\PostResource', 'App\Models\TagResource', 'App\Models\UserResource'])
        ->and($report['resources']['App\Models\CommentResource'])->toBe([
            'json' => ['fields' => [['name' => 'id', 'json' => 'integer', 'optional' => false, 'location' => 'app/Models/CommentResource.php:17']], 'others' => false],
            'doubts' => [],
        ])
        ->and(array_column($report['resources']['App\Models\PostResource']['json']['fields'], 'json', 'name'))->toMatchArray([
            'summary' => ['one_of' => ['string', 'null']],
            'author' => ['resource' => 'App\Models\UserResource', 'collection' => false, 'wraps' => ['one_of' => [['fields' => [], 'others' => true], 'null']]],
            'comments' => ['resource' => 'App\Models\CommentResource', 'collection' => true, 'wraps' => ['list' => ['fields' => [], 'others' => true]]],
        ])
        ->and($report['resources']['App\Models\TagResource']['doubts'])->toBe([
            ['location' => null, 'reason' => 'Nexus does not know the model App\Models\TagResource wraps, so it cannot tell the JSON of its attributes.'],
        ]);
});

it('prints the contract as an OpenAPI document of a schema for each resource', function (): void {
    $tester = runContract(['--format' => 'openapi']);
    $document = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
    $schemas = $document['components']['schemas'];

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getErrorOutput())->toBe('')
        ->and($document['openapi'])->toBe('3.1.0')
        ->and($document['info']['version'])->toBe('unversioned')
        ->and(array_keys($schemas))->toBe(['App.Models.CommentResource', 'App.Models.NoteResource', 'App.Models.PostResource', 'App.Models.TagResource', 'App.Models.UserResource'])
        ->and($schemas['App.Models.CommentResource'])->toBe([
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer']],
            'required' => ['id'],
            'additionalProperties' => false,
        ])
        ->and($schemas['App.Models.NoteResource'])->toBe(['anyOf' => [
            ['type' => 'object', 'properties' => ['summary' => ['type' => 'string'], 'flag' => ['type' => 'boolean']], 'additionalProperties' => false],
            ['type' => 'array', 'maxItems' => 0],
        ]])
        ->and($schemas['App.Models.PostResource']['properties'])->toMatchArray([
            'summary' => ['type' => ['string', 'null']],
            'author' => ['anyOf' => [['$ref' => '#/components/schemas/App.Models.UserResource'], ['type' => 'null']]],
            'comments' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/App.Models.CommentResource']],
            'flag' => ['type' => 'boolean'],
        ])
        ->and($schemas['App.Models.PostResource']['required'])->not->toContain('flag')
        ->and($schemas['App.Models.TagResource'])->toBe([
            'type' => 'object',
            'properties' => ['name' => ['description' => 'Nexus for Laravel cannot tell this JSON.'], 'kind' => ['type' => 'string']],
            'required' => ['name', 'kind'],
            'additionalProperties' => false,
            'x-nexus-doubts' => [
                ['location' => null, 'reason' => 'Nexus does not know the model App\Models\TagResource wraps, so it cannot tell the JSON of its attributes.'],
            ],
        ]);
});

it('prints the contract as TypeScript, a type for each resource', function (): void {
    $tester = runContract(['--format' => 'typescript']);

    expect($tester->getStatusCode())->toBe(Command::SUCCESS)
        ->and($tester->getErrorOutput())->toBe('')
        ->and($tester->getDisplay())
        ->toContain("/**\n * The JSON of App\\Models\\CommentResource.\n */\nexport type CommentResource = {\n    id: number;\n};")
        ->toContain("export type NoteResource = {\n    summary?: string;\n    flag?: boolean;\n} | [];")
        ->toContain("    price: number | null;\n", "    author: UserResource | null;\n", "    comments: CommentResource[];\n", "    flag?: boolean;\n")
        ->toContain(" * Nexus for Laravel cannot tell all of it:\n"
            . " * - Nexus does not know the model App\\Models\\TagResource wraps, so it cannot tell the JSON of its attributes.\n"
            . " */\nexport type TagResource = {\n    name: unknown;\n    kind: string;\n};");
});

it('refuses a directory that is not a Laravel project', function (): void {
    $tester = new CommandTester(new Application()->find('contract'));
    $tester->execute(['path' => fixturePath('not-laravel')], ['decorated' => false, 'capture_stderr_separately' => true]);

    expect($tester->getStatusCode())->toBe(Command::FAILURE)
        ->and($tester->getDisplay())->toBe('')
        ->and(flatten($tester->getErrorOutput()))->toContain('[ERROR]');
});

it('refuses an unknown format', function (): void {
    $tester = runContract(['--format' => 'xml']);

    expect($tester->getStatusCode())->toBe(Command::INVALID)
        ->and(flatten($tester->getErrorOutput()))->toContain('The --format option must be "text" or "json" or "openapi" or "typescript".');
});
