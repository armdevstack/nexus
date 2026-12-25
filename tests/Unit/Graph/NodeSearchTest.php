<?php

declare(strict_types=1);

use Nexus\Graph\Confidence;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\NodeSearch;

/**
 * A graph of a post model and a post resource of one name, their table and two columns.
 */
function searchedGraph(): Graph
{
    $graph = new Graph();
    $graph->addNode(new Node(NodeId::model('App\Post'), NodeKind::Model, 'App\Post'));
    $graph->addNode(new Node(NodeId::resource('App\Post'), NodeKind::Resource, 'App\Post'));
    $graph->addNode(new Node(NodeId::table('posts'), NodeKind::Table, 'posts'));
    $graph->addNode(new Node(NodeId::column('posts', 'id'), NodeKind::Column, 'posts.id'));
    $graph->addNode(new Node(NodeId::column('posts', 'title'), NodeKind::Column, 'posts.title'));
    $graph->addEdge(new Edge(NodeId::model('App\Post'), NodeId::table('posts'), EdgeKind::MapsTo, Confidence::Inferred));
    $graph->addEdge(new Edge(NodeId::resource('App\Post'), NodeId::model('App\Post'), EdgeKind::Wraps, Confidence::Certain));
    $graph->addEdge(new Edge(NodeId::table('posts'), NodeId::column('posts', 'id'), EdgeKind::HasColumn, Confidence::Certain));

    return $graph;
}

/**
 * @param list<Node> $nodes
 *
 * @return list<string> their ids
 */
function nodeIds(array $nodes): array
{
    return array_map(static fn(Node $node): string => $node->id->value, $nodes);
}

it('finds the nodes whose id holds the text, in any case, of one kind or of all', function (string $text, ?NodeKind $kind, array $expected): void {
    expect(nodeIds(new NodeSearch()->find(searchedGraph(), $text, $kind)))->toBe($expected);
})->with([
    'a part of a name' => ['POST', null, ['column:posts.id', 'column:posts.title', 'model:App\Post', 'resource:App\Post', 'table:posts']],
    'a part of a name, of one kind' => ['post', NodeKind::Column, ['column:posts.id', 'column:posts.title']],
    'a part of an id with its kind' => ['table:', null, ['table:posts']],
    'every node of a kind' => ['', NodeKind::Model, ['model:App\Post']],
    'a text no id holds' => ['comments', null, []],
]);

it('tells the nodes a name stands for: the id, else the label in any case', function (string $name, ?NodeKind $kind, array $expected): void {
    expect(nodeIds(new NodeSearch()->named(searchedGraph(), $name, $kind)))->toBe($expected);
})->with([
    'an id' => ['table:posts', null, ['table:posts']],
    'the name of a table' => ['Posts', null, ['table:posts']],
    'the name of a column' => ['posts.title', null, ['column:posts.title']],
    'a class two nodes share' => ['App\Post', null, ['model:App\Post', 'resource:App\Post']],
    'that class, of one kind' => ['\App\Post', NodeKind::Resource, ['resource:App\Post']],
    'a part of a name' => ['post', null, []],
    'an id of another kind than asked' => ['table:posts', NodeKind::Model, []],
]);

it('gives the edges that arrive at a node, of one kind or of all', function (): void {
    $graph = searchedGraph();

    expect(array_map(static fn(Edge $edge): string => $edge->key(), $graph->edgesTo(NodeId::model('App\Post'))))->toBe(['resource:App\Post|wraps|model:App\Post'])
        ->and($graph->edgesTo(NodeId::model('App\Post'), EdgeKind::Uses))->toBe([])
        ->and(array_map(static fn(Edge $edge): string => $edge->key(), $graph->edgesTo(NodeId::table('posts'), EdgeKind::MapsTo)))->toBe(['model:App\Post|maps_to|table:posts']);
});
