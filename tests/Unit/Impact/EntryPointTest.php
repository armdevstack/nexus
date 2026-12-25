<?php

declare(strict_types=1);

use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Impact\EntryPoint;

it('reads an action, a job, a listener or a resource of the project as an entry, with the methods Laravel runs on it', function (Node $node, ?array $expected): void {
    $entry = EntryPoint::of($node);

    expect($entry === null ? null : [$entry->class, $entry->methods])->toBe($expected);
})->with([
    'an action' => [new Node(NodeId::action('App\Http\Controllers\PostController', 'index'), NodeKind::Action, 'PostController@index', ['class' => 'App\Http\Controllers\PostController', 'method' => 'index', 'in_project' => true]), ['App\Http\Controllers\PostController', ['index']]],
    'a job and its hooks' => [new Node(NodeId::job('App\Jobs\SendInvoice'), NodeKind::Job, 'App\Jobs\SendInvoice', ['class' => 'App\Jobs\SendInvoice', 'method' => 'handle', 'methods' => ['handle', 'failed'], 'in_project' => true]), ['App\Jobs\SendInvoice', ['handle', 'failed']]],
    'a resource and what Laravel runs on it as it sends it' => [new Node(NodeId::resource('App\Http\Resources\PostResource'), NodeKind::Resource, 'App\Http\Resources\PostResource', ['class' => 'App\Http\Resources\PostResource', 'method' => 'toArray', 'methods' => ['toArray', 'with'], 'in_project' => true]), ['App\Http\Resources\PostResource', ['toArray', 'with']]],
    'a resource that takes every method from Laravel' => [new Node(NodeId::resource('App\Http\Resources\TagResource'), NodeKind::Resource, 'App\Http\Resources\TagResource', ['class' => 'App\Http\Resources\TagResource', 'method' => null, 'methods' => [], 'in_project' => true]), null],
    'an action of a package' => [new Node(NodeId::action('Laravel\Horizon\HomeController', 'index'), NodeKind::Action, 'HomeController@index', ['class' => 'Laravel\Horizon\HomeController', 'method' => 'index', 'in_project' => false]), null],
    'an action of a closure' => [new Node(NodeId::action('Closure', 'closure'), NodeKind::Action, 'Closure', ['in_project' => true]), null],
    'a model' => [new Node(NodeId::model('App\Models\Post'), NodeKind::Model, 'Post', ['class' => 'App\Models\Post', 'method' => 'save', 'in_project' => true]), null],
]);
