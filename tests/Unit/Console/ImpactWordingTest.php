<?php

declare(strict_types=1);

use Nexus\Console\Report\ImpactWording;
use Nexus\Graph\Confidence;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Graph\SourceLocation;
use Nexus\Impact\Affected;
use Nexus\Impact\ChangeSet;
use Nexus\Impact\ImpactResult;

/**
 * @param list<Node> $nodes the nodes of the graph
 * @param list<Node> $affected those the change reaches, through a changed method of a service
 */
function impactOver(array $nodes, array $affected): ImpactResult
{
    $graph = new Graph();
    array_map($graph->addNode(...), $nodes);
    $analysis = analysisResult(services()->projectLoader()->load(fixturePath('blog')), $graph);
    $because = static fn(Node $node): Affected => new Affected($node, Confidence::Inferred, ['code:App\Services\Ledger::record', $node->id->value], new SourceLocation('app/Services/Ledger.php', 7));

    return new ImpactResult($analysis, 'main', new ChangeSet(), array_map($because, $affected), 0.0);
}

it('counts the routes, jobs, listeners and resources a change may affect, and says why each is', function (): void {
    $route = new Node(NodeId::route('POST', 'payments'), NodeKind::Route, 'POST /payments');
    $job = new Node(NodeId::job('App\Jobs\SettlePayment'), NodeKind::Job, 'App\Jobs\SettlePayment');
    $listener = static fn(string $class): Node => new Node(NodeId::listener($class, 'handle'), NodeKind::Listener, "{$class}@handle");
    $resource = new Node(NodeId::resource('App\Http\Resources\PaymentResource'), NodeKind::Resource, 'App\Http\Resources\PaymentResource');
    $nodes = [$route, $job, $listener('App\Listeners\SendReceipt'), $listener('App\Listeners\NotifyAccounting'), $resource];
    $result = impactOver($nodes, $nodes);
    $wording = new ImpactWording();

    expect($wording->headline($result))->toBe('1 route, 1 job, 2 listeners and 1 resource')
        ->and($wording->because($result->affected(NodeKind::Job)[0]))->toBe('Ledger::record() (app/Services/Ledger.php:7)')
        ->and($wording->because($result->affected(NodeKind::Listener)[0]))->toBe('Ledger::record() (app/Services/Ledger.php:7)')
        ->and($wording->because($result->affected(NodeKind::Resource)[0]))->toBe('Ledger::record() (app/Services/Ledger.php:7)')
        ->and(new ImpactWording()->shownKinds($result))->toBe(ImpactResult::KINDS);
});

it('leaves the jobs, listeners and resources out of what it counts and shows when the project has none', function (): void {
    $route = new Node(NodeId::route('GET', 'posts'), NodeKind::Route, 'GET /posts');
    $result = impactOver([$route], [$route]);

    expect(new ImpactWording()->headline($result))->toBe('1 route')
        ->and(new ImpactWording()->headline(impactOver([], [])))->toBe('0 routes')
        ->and(new ImpactWording()->shownKinds($result))->toBe([NodeKind::Route, NodeKind::Action, NodeKind::Model, NodeKind::Table, NodeKind::Migration]);
});

it('shows the jobs of a project that has jobs and no listener or resource, and counts them alone', function (): void {
    $job = new Node(NodeId::job('App\Jobs\SettlePayment'), NodeKind::Job, 'App\Jobs\SettlePayment');
    $result = impactOver([$job], [$job]);

    expect(new ImpactWording()->headline($result))->toBe('0 routes and 1 job')
        ->and(new ImpactWording()->shownKinds($result))->toBe([NodeKind::Route, NodeKind::Action, NodeKind::Job, NodeKind::Model, NodeKind::Table, NodeKind::Migration]);
});
