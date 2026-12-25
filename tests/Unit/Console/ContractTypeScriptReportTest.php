<?php

declare(strict_types=1);

use Nexus\Api\ApiContract;
use Nexus\Api\TypedValue;
use Nexus\Console\Report\ContractTypeScriptReport;
use Nexus\Diagnostics\Doubt;
use Nexus\Graph\Graph;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\FieldValue;
use Nexus\Laravel\ListValue;
use Nexus\Laravel\ObjectValue;
use Nexus\Laravel\ResourceField;
use Nexus\Laravel\ResourceValue;
use Nexus\Laravel\ScalarValue;
use Nexus\Laravel\UnionValue;
use Nexus\Project\Project;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The TypeScript contract of the resources, of a project with no diagnostics.
 *
 * @param array<string, TypedValue> $resources the JSON of each resource, by class
 */
function typeScriptOf(array $resources): string
{
    $output = new BufferedOutput();
    new ContractTypeScriptReport('test')->render(
        analysisResult(new Project('/projects/shop', '12.0.0', []), new Graph()),
        new ApiContract($resources),
        new SymfonyStyle(new ArrayInput([]), $output),
    );

    return $output->fetch();
}

/**
 * A field of a resource, written at line 1 of its file.
 */
function jsonField(string $name, FieldValue $value, bool $optional = false): ResourceField
{
    return new ResourceField($name, $value, $optional, new SourceLocation('app/Http/Resources/Resource.php', 1));
}

it('names each type by the short name of its class, or by the whole class where two share one', function (): void {
    $user = new TypedValue(new ObjectValue([jsonField('id', ScalarValue::Integer)]));
    $typeScript = typeScriptOf([
        'App\Http\Resources\V1\UserResource' => $user,
        'App\Http\Resources\V2\UserResource' => $user,
        'App\Http\Resources\any' => $user,
        'App\Http\Resources\TeamResource' => new TypedValue(new ObjectValue([
            jsonField('owner', new ResourceValue('App\Http\Resources\V2\UserResource', false, new ObjectValue())),
            jsonField('members', new ResourceValue('App\Http\Resources\V1\UserResource', true, new ListValue(new ObjectValue()))),
            jsonField('guest', new ResourceValue('App\Http\Resources\any', false, UnionValue::of(new ObjectValue(), ScalarValue::Null))),
            jsonField('vendor', new ResourceValue('Vendor\Package\ThingResource', false, new ObjectValue())),
        ])),
    ]);

    expect($typeScript)
        ->toContain('export type App_Http_Resources_V1_UserResource = {', 'export type App_Http_Resources_V2_UserResource = {', 'export type any_ = {')
        ->toContain("export type TeamResource = {\n"
            . "    owner: App_Http_Resources_V2_UserResource;\n"
            . "    members: App_Http_Resources_V1_UserResource[];\n"
            . "    guest: any_ | null;\n"
            . "    vendor: unknown;\n"
            . '};');
});

it('writes the type of each kind of value', function (): void {
    $typeScript = typeScriptOf(['App\Http\Resources\PostResource' => new TypedValue(new ObjectValue([
        jsonField('id', ScalarValue::Integer),
        jsonField('price', UnionValue::of(ScalarValue::Integer, ScalarValue::Number, ScalarValue::Null)),
        jsonField('tags', new ListValue(UnionValue::of(ScalarValue::String, ScalarValue::Null))),
        jsonField('created-at', ScalarValue::String, optional: true),
        jsonField('0', ScalarValue::Boolean),
        jsonField('meta', new ObjectValue([jsonField('pinned', ScalarValue::Boolean, optional: true)])),
        jsonField('empty', new ObjectValue()),
        jsonField('author', new ObjectValue([], new Doubt('Nexus does not tell the fields of the JSON of App\Models\User, which the relation loads.'))),
    ]))]);

    expect($typeScript)->toContain("export type PostResource = {\n"
        . "    id: number;\n"
        . "    price: number | null;\n"
        . "    tags: (string | null)[];\n"
        . "    \"created-at\"?: string;\n"
        . "    \"0\": boolean;\n"
        . "    meta: {\n"
        . "        pinned?: boolean;\n"
        . "    } | [];\n"
        . "    empty: [];\n"
        . "    author: {\n"
        . "        [field: string]: unknown;\n"
        . "    } | [];\n"
        . '};');
});

it('keeps the doubts of a resource on their lines and inside its comment', function (): void {
    $typeScript = typeScriptOf(['App\Http\Resources\PostResource' => new TypedValue(new ObjectValue(), [
        new Doubt("Nexus cannot tell the JSON of posts.a */ b\nexport const x = 1;", new SourceLocation('app/Models/Post.php', 7)),
    ])]);

    expect($typeScript)->toContain("/**\n"
        . " * The JSON of App\\Http\\Resources\\PostResource.\n"
        . " *\n"
        . " * Nexus for Laravel cannot tell all of it:\n"
        . " * - app/Models/Post.php:7 Nexus cannot tell the JSON of posts.a *\\/ b␤export const x = 1;\n"
        . " */\n"
        . 'export type PostResource = [];');
});
