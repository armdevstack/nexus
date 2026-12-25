<?php

declare(strict_types=1);

namespace Nexus\Console\Mcp;

use Nexus\Graph\NodeKind;
use Nexus\Mcp\Arguments;
use Nexus\Mcp\InvalidArguments;
use Nexus\Mcp\Tool;
use Nexus\Mcp\ToolDefinition;
use Symfony\Component\Console\Application;

/**
 * The tools the server of Nexus offers a coding agent: each runs one command of Nexus on the
 * project the server was started for, and gives its JSON report.
 */
final readonly class NexusTools
{
    /**
     * How a coding agent is told to use the tools together.
     */
    public const string INSTRUCTIONS = 'Nexus for Laravel reads a Laravel project into a graph of routes, controller actions, jobs, listeners, API resources, models, tables, columns and migrations. '
        . 'Before changing a method, a class, a table or a column, call nexus_impact with `changes` to see the routes, actions, jobs, models and tests the change can reach; after changing code, call it with `base` to see what the work so far reaches. '
        . 'Use nexus_graph_find and nexus_graph_node to learn what a model, a table or a route is tied to, instead of searching the text of the project. '
        . 'nexus_check finds models and API resources that no longer agree with the database schema, nexus_contract tells the JSON each API resource gives, and nexus_rules holds the routes against the rules the project sets for them. '
        . 'Every result names files and lines of the project; `certain` means the code states a relation, `inferred` that it follows a Laravel convention or a call through another object.';

    /**
     * @param Application $application the commands of Nexus, by name
     * @param array<string, mixed> $project what every command is given: the `path` of the
     *                                      project
     * @param array<string, mixed> $running what the commands that may run project code are
     *                                      given too: `--php` and `--static`
     *
     * @return list<Tool> in the order a client lists them
     */
    public function of(Application $application, array $project, array $running): array
    {
        $analysed = [...$project, ...$running];

        return [
            new CommandTool($this->impact(), $application->find('impact'), $this->impactOptions(...), $analysed),
            new CommandTool($this->graphFind(), $application->find('graph'), static fn(Arguments $arguments): array => [
                '--find' => $arguments->string('text') ?? '',
                '--kind' => $arguments->string('kind'),
            ], $analysed),
            new CommandTool($this->graphNode(), $application->find('graph'), static fn(Arguments $arguments): array => [
                '--node' => $arguments->required('node'),
                '--kind' => $arguments->string('kind'),
            ], $analysed),
            new CommandTool($this->check(), $application->find('check'), static fn(Arguments $arguments): array => [], $project),
            new CommandTool($this->contract(), $application->find('contract'), static fn(Arguments $arguments): array => [], $project),
            new CommandTool($this->contractChanges(), $application->find('contract:changes'), static fn(Arguments $arguments): array => ['--base' => $arguments->required('base')], $project),
            new CommandTool($this->rules(), $application->find('rules'), static fn(Arguments $arguments): array => [], [...$project, '--php' => $running['--php'] ?? null]),
        ];
    }

    private function impact(): ToolDefinition
    {
        return new ToolDefinition(
            'nexus_impact',
            'Impact of a change',
            'Shows what a change can affect in the Laravel project: routes, controller actions, jobs, listeners, API resources, models, tables and migrations, each with the path from the change and a confidence, and the tests to run when the project has a coverage report. '
                . 'Give `changes` to ask about a change before making it, or `base` to measure the changes made since a git revision, uncommitted files included. Give one of the two.',
            [
                'changes' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'What is about to change, before it is changed: a method as "App\\Models\\Post::publish", a class, trait, interface or enum by its full name, or a node of the graph such as "table:posts", "posts" or "posts.title" (a column stands for its table).',
                ],
                'base' => ['type' => 'string', 'description' => 'The branch, tag or commit the changes are measured from, such as "main" or "origin/main".'],
                'coverage' => ['type' => 'string', 'description' => 'The directory of a PHPUnit or Pest XML coverage report, to list the tests to run. Left out, the report `nexus coverage` wrote is read when there is one.'],
            ],
        );
    }

    /**
     * @return array<string, mixed> the options of `impact` for the arguments of a call
     *
     * @throws InvalidArguments
     */
    private function impactOptions(Arguments $arguments): array
    {
        $changes = $arguments->strings('changes');
        $base = $arguments->string('base');

        if (($changes === []) === ($base === null || $base === '')) {
            throw InvalidArguments::because('Give "changes", what is about to change, or "base", the revision the changes made are measured from; one of the two.');
        }

        return ['--of' => $changes, '--base' => $base, '--coverage' => $arguments->string('coverage')];
    }

    private function graphFind(): ToolDefinition
    {
        return new ToolDefinition(
            'nexus_graph_find',
            'Find nodes of the graph',
            'Lists the nodes of the graph of the Laravel project whose id holds a text, in any case, with the file and line that declares each: routes, actions, jobs, listeners, models, API resources, tables, columns, dropped columns and migrations. '
                . 'Give `kind` alone to list every node of a kind, such as every route or every model. Show one node and what it is tied to with nexus_graph_node.',
            [
                'text' => ['type' => 'string', 'description' => 'A part of an id, such as "post", "users.email" or "GET /api".'],
                'kind' => $this->kind(),
            ],
        );
    }

    private function graphNode(): ToolDefinition
    {
        return new ToolDefinition(
            'nexus_graph_node',
            'Show a node of the graph',
            'Shows one node of the graph of the Laravel project: its attributes (the columns and types of a table through its edges, the middleware and action of a route, the table of a model), where the source declares it, '
                . 'and every edge that leaves it and arrives at it, one step away, each with its confidence and the line that states it. For what a change reaches through several steps, call nexus_impact.',
            [
                'node' => ['type' => 'string', 'description' => 'The id of the node, such as "table:posts", "model:App\\Models\\Post" or "route:GET /posts/{post}", or its name alone, such as "posts", "posts.user_id" or "App\\Models\\Post", when one node has it.'],
                'kind' => $this->kind(),
            ],
            ['node'],
        );
    }

    private function check(): ToolDefinition
    {
        return new ToolDefinition(
            'nexus_check',
            'Check models against the schema',
            'Lists every place where a model or an API resource of the Laravel project breaks what the database schema of its migrations sets: an accessor that cannot take the null its column allows, '
                . 'a fillable attribute, a default, a cast or a resource field left on a dropped or renamed column, a timestamp, soft delete or relation key column its table lacks. It reads the source only. Call it after changing a migration, a model or an API resource.',
        );
    }

    private function contract(): ToolDefinition
    {
        return new ToolDefinition(
            'nexus_contract',
            'JSON of the API resources',
            'Tells the JSON each API resource of the Laravel project gives, field by field, with the JSON type of each field, whether it may be missing or null, and what Nexus cannot tell and why. It reads the source only.',
        );
    }

    private function contractChanges(): ToolDefinition
    {
        return new ToolDefinition(
            'nexus_contract_changes',
            'Changes of the API contract',
            'Compares the JSON each API resource gives now with the JSON it gave at a git revision, and says which changes break a client of the API: a field that went, may now be missing, or holds other JSON. '
                . 'It reads the source only, and keeps the files of the revision in .nexus/base of the project while it runs.',
            ['base' => ['type' => 'string', 'description' => 'The branch, tag or commit to compare with, such as "main".']],
            ['base'],
            readsOnly: false,
        );
    }

    private function rules(): ToolDefinition
    {
        return new ToolDefinition(
            'nexus_rules',
            'Rules of the project for its routes',
            'Holds the routes of the Laravel project against the rules it sets in nexus.json, such as "a route that writes users has a can middleware", and lists each route that breaks one, '
                . 'with its action and the line of the write or the use that makes the rule about it. It lists the routes through the artisan of the project. Call it after adding or changing a route or a controller.',
        );
    }

    /**
     * @return array<string, mixed> the schema of the argument that keeps a tool to one kind of
     *                              node
     */
    private function kind(): array
    {
        return [
            'type' => 'string',
            'enum' => array_map(static fn(NodeKind $kind): string => $kind->value, NodeKind::cases()),
            'description' => 'Only nodes of this kind.',
        ];
    }
}
