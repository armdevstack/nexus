<?php

declare(strict_types=1);

use Nexus\Graph\Confidence;
use Nexus\Graph\DanglingEdge;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;

function tableNode(string $name): Node
{
    return new Node(NodeId::table($name), NodeKind::Table, $name);
}

it('keeps one node per id and lists nodes sorted by id', function (): void {
    $graph = new Graph();
    $graph->addNode(tableNode('users'));
    $graph->addNode(tableNode('posts'));
    $graph->addNode(new Node(NodeId::table('users'), NodeKind::Table, 'users', ['created_by' => 'create_users']));

    expect(array_map(static fn(Node $node): string => $node->id->value, $graph->nodes()))
        ->toBe(['table:posts', 'table:users'])
        ->and($graph->node(NodeId::table('users'))?->attributes)->toBe(['created_by' => 'create_users']);
});

it('refuses an edge to a node that is not in the graph', function (): void {
    $graph = new Graph();
    $graph->addNode(tableNode('posts'));

    $graph->addEdge(new Edge(NodeId::table('posts'), NodeId::column('posts', 'id'), EdgeKind::HasColumn, Confidence::Certain));
})->throws(DanglingEdge::class, 'points to unknown node column:posts.id');

it('finds the edges that leave a node', function (): void {
    $graph = new Graph();

    foreach (['posts', 'users', 'comments'] as $table) {
        $graph->addNode(tableNode($table));
    }

    $graph->addEdge(new Edge(NodeId::table('posts'), NodeId::table('users'), EdgeKind::References, Confidence::Certain));
    $graph->addEdge(new Edge(NodeId::table('comments'), NodeId::table('posts'), EdgeKind::References, Confidence::Inferred));

    expect(describeEdges($graph, EdgeKind::References))->toBe([
        'table:comments -> table:posts (inferred)',
        'table:posts -> table:users (certain)',
    ])->and($graph->edgesFrom(NodeId::table('posts')))->toHaveCount(1);
});

it('rests a relation on its weakest step', function (): void {
    expect(Confidence::Certain->and(Confidence::Inferred))->toBe(Confidence::Inferred)
        ->and(Confidence::Inferred->and(Confidence::Certain))->toBe(Confidence::Inferred)
        ->and(Confidence::Certain->and(Confidence::Certain))->toBe(Confidence::Certain)
        ->and(Confidence::Certain->isStrongerThan(Confidence::Inferred))->toBeTrue()
        ->and(Confidence::Observed->isStrongerThan(Confidence::Certain))->toBeFalse();
});

it('tells the kinds of node whose code Laravel runs on its own', function (): void {
    $entries = array_filter(NodeKind::cases(), static fn(NodeKind $kind): bool => $kind->isEntry());

    expect(array_values($entries))->toBe([NodeKind::Action, NodeKind::Job, NodeKind::Listener, NodeKind::Resource]);
});
