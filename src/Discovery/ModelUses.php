<?php

declare(strict_types=1);

namespace Nexus\Discovery;

use Nexus\Graph\Confidence;
use Nexus\Graph\Edge;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Graph;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\SourceLocation;
use Nexus\Laravel\RowWrites;
use Nexus\Php\CallGraph;
use Nexus\Php\ClassIndex;
use Nexus\Php\FrameworkCall;
use Nexus\Php\ReachedMethod;

/**
 * Links code Laravel runs on its own, such as a controller action, to the models it uses: a
 * model the code names in a method it reaches, and a model whose rows a call in such a method
 * writes. Certain in the methods Laravel calls, inferred in those they call in turn.
 */
final readonly class ModelUses
{
    /**
     * @param RowWrites $writes tells the calls that write rows of the table of a model
     */
    public function __construct(
        private RowWrites $writes,
    ) {}

    /**
     * Adds one `uses` edge from the node to each model of the graph the methods name, at the
     * first place a method names it, and one `writes` edge to each model a call of theirs
     * writes rows of, at the first such call; certain when a method Laravel calls itself names
     * the model or makes the call.
     *
     * @param list<ReachedMethod> $reached the methods the node runs, those Laravel calls at no
     *                                     hop
     * @param CallGraph $calls tells the class each call of a method of the framework is made on
     */
    public function add(Node $node, array $reached, Graph $graph, ClassIndex $classes, CallGraph $calls): void
    {
        // Both are keyed by the model, so their values are joined, not their keys.
        foreach ([...array_values($this->uses($node, $reached, $graph, $classes)), ...array_values($this->written($node, $reached, $graph, $calls))] as $edge) {
            $graph->addEdge($edge);
        }
    }

    /**
     * @param list<ReachedMethod> $reached
     *
     * @return array<string, Edge> the `uses` edge to each model, by its id
     */
    private function uses(Node $node, array $reached, Graph $graph, ClassIndex $classes): array
    {
        $uses = [];

        foreach ($reached as $method) {
            foreach ($method->method->names() as $name => $location) {
                $model = $classes->find($name)?->name;
                $edge = $model !== null && $graph->hasNode(NodeId::model($model)) ? new Edge($node->id, NodeId::model($model), EdgeKind::Uses, $method->hops === 0 ? Confidence::Certain : Confidence::Inferred, $location) : null;

                if ($edge !== null && $this->isBetter($edge, $uses[$edge->target->value] ?? null)) {
                    $uses[$edge->target->value] = $edge;
                }
            }
        }

        return $uses;
    }

    /**
     * @param list<ReachedMethod> $reached
     *
     * @return array<string, Edge> the `writes` edge to each model, by its id
     */
    private function written(Node $node, array $reached, Graph $graph, CallGraph $calls): array
    {
        $writes = [];

        foreach ($reached as $method) {
            foreach ($calls->frameworkCalls($method) as $call) {
                $edge = $this->writes->writes($call->method, $call->on) && $graph->hasNode(NodeId::model($call->class)) ? $this->write($node, $method, $call) : null;

                if ($edge !== null && $this->isBetter($edge, $writes[$edge->target->value] ?? null)) {
                    $writes[$edge->target->value] = $edge;
                }
            }
        }

        return $writes;
    }

    /**
     * The edge for a call that writes rows of a model, with the line of the call.
     */
    private function write(Node $node, ReachedMethod $method, FrameworkCall $call): Edge
    {
        $file = $method->method->owner->location->file;

        return new Edge(
            $node->id,
            NodeId::model($call->class),
            EdgeKind::Writes,
            $method->hops === 0 ? Confidence::Certain : Confidence::Inferred,
            $call->line === null ? $method->method->owner->location : new SourceLocation($file, $call->line),
        );
    }

    /**
     * Whether the edge takes the place of the one found before: the first place a model is
     * named, or written, stands, unless a later one is certain and it is not.
     */
    private function isBetter(Edge $edge, ?Edge $found): bool
    {
        return $found === null || ($edge->confidence === Confidence::Certain && $found->confidence !== Confidence::Certain);
    }
}
