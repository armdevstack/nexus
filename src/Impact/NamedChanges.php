<?php

declare(strict_types=1);

namespace Nexus\Impact;

use Nexus\Analysis\AnalysisResult;
use Nexus\Graph\EdgeKind;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Graph\NodeSearch;
use Nexus\Php\ClassInfo;

/**
 * Places changes that are named, not made: what a person or a coding agent is about to change,
 * for an impact analysis to follow before a line is written. A name is a method of the
 * project (`App\Models\Post::publish`), a class, trait, interface or enum of it, or a node of
 * the graph, by its id or its name alone (`table:posts`, `posts`).
 */
final readonly class NamedChanges
{
    private const string METHOD_SEPARATOR = '::';

    /**
     * What parts the class from the method in the label of an action or a listener.
     */
    private const string ACTION_SEPARATOR = '@';

    /**
     * The kinds of node that are a class of the project, or a method of one.
     */
    private const array CODE_KINDS = [NodeKind::Action, NodeKind::Job, NodeKind::Listener, NodeKind::Model, NodeKind::Resource];

    /**
     * @param NodeSearch $nodes finds the node of the graph a name stands for
     */
    public function __construct(
        private NodeSearch $nodes,
    ) {}

    /**
     * @param list<string> $names what is to change
     *
     * @return ChangeSet a change in each method named, in the body of each class named, which
     *                   reaches every method run on it, and in each node named, at the line
     *                   the source declares each
     *
     * @throws ChangesUnavailable when a name stands for nothing Nexus read, or for several
     *                            nodes, or for a node no line of the source declares
     */
    public function of(AnalysisResult $analysis, array $names): ChangeSet
    {
        $code = [];
        $nodes = [];

        foreach ($names as $name) {
            $change = $this->change($analysis, ltrim($name, '\\'));

            if ($change instanceof CodeChange) {
                $code[$change->key()] = $change;
            } else {
                $nodes[$change->node->value] = $change;
            }
        }

        ksort($code, SORT_STRING);
        ksort($nodes, SORT_STRING);

        return new ChangeSet(array_values($code), array_values($nodes));
    }

    /**
     * @throws ChangesUnavailable
     */
    private function change(AnalysisResult $analysis, string $name): CodeChange|NodeChange
    {
        if (str_contains($name, self::METHOD_SEPARATOR)) {
            return $this->inMethod($analysis, ...explode(self::METHOD_SEPARATOR, $name, 2));
        }

        $class = $analysis->classes->declaration($name);

        return $class === null ? $this->inNode($analysis, $name) : CodeChange::inBody($class->name, $class->location);
    }

    /**
     * @throws ChangesUnavailable
     */
    private function inMethod(AnalysisResult $analysis, string $class, string $method): CodeChange
    {
        $declaration = $analysis->classes->declaration($class);
        $location = $declaration?->methodLocation($method);

        if ($declaration === null) {
            throw ChangesUnavailable::named("Nexus read no class, trait, interface or enum {$class} in the project.");
        }

        if ($location === null) {
            throw ChangesUnavailable::named("{$declaration->name} declares no method {$method}() itself. Name the class or the trait that declares it.");
        }

        return CodeChange::inMethod($declaration->name, $this->declaredName($declaration, $method, $location->line), $location);
    }

    /**
     * The name of the method as the class writes it, whatever case it was named in.
     */
    private function declaredName(ClassInfo $class, string $method, int $line): string
    {
        return $class->methodAt($line) ?? $method;
    }

    /**
     * A change in the node the name stands for: in its code for a node that is a class or a
     * method of the project, such as a job or an action, else in the node itself. A column
     * stands for its table, which is what the graph ties models to.
     *
     * @throws ChangesUnavailable
     */
    private function inNode(AnalysisResult $analysis, string $name): CodeChange|NodeChange
    {
        $named = $this->nodes->named($analysis->graph, $name);

        if ($named === []) {
            throw ChangesUnavailable::named("Nexus read no class, method or node {$name} in the project. Name a method as Class::method, a class by its full name, or a node of the graph, which `graph --find` lists.");
        }

        if (count($named) > 1) {
            throw ChangesUnavailable::named("{$name} names " . count($named) . ' nodes: ' . implode(', ', array_map(static fn(Node $node): string => $node->id->value, $named)) . '. Name one by its id.');
        }

        return $this->inCode($analysis, $named[0]) ?? $this->inGraph($analysis, $named[0]);
    }

    /**
     * @return CodeChange|null the change in the class or the method the node is, null for a
     *                         node that is neither, or whose class is outside the project
     *
     * @throws ChangesUnavailable
     */
    private function inCode(AnalysisResult $analysis, Node $node): ?CodeChange
    {
        $parts = explode(self::ACTION_SEPARATOR, $node->label, 2);
        $declaration = in_array($node->kind, self::CODE_KINDS, true) ? $analysis->classes->declaration($parts[0]) : null;

        return match (true) {
            $declaration === null => null,
            isset($parts[1]) => $this->inMethod($analysis, $parts[0], $parts[1]),
            default => CodeChange::inBody($declaration->name, $declaration->location),
        };
    }

    /**
     * @throws ChangesUnavailable
     */
    private function inGraph(AnalysisResult $analysis, Node $node): NodeChange
    {
        if ($node->location === null) {
            throw ChangesUnavailable::named("No line of the source declares {$node->id->value}, so a change cannot start from it. Name the code behind it, such as the action of a route.");
        }

        $table = in_array($node->kind, [NodeKind::Column, NodeKind::DroppedColumn], true)
            ? ($analysis->graph->edgesTo($node->id, EdgeKind::HasColumn)[0] ?? $analysis->graph->edgesTo($node->id, EdgeKind::HadColumn)[0] ?? null)
            : null;

        return new NodeChange($table === null ? $node->id : $table->source, $node->location);
    }
}
