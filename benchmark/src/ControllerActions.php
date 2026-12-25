<?php

declare(strict_types=1);

namespace Nexus\Benchmark;

use Nexus\Analysis\AnalysisContext;
use Nexus\Analysis\Collector;
use Nexus\Graph\Node;
use Nexus\Graph\NodeId;
use Nexus\Graph\NodeKind;
use Nexus\Php\ClassInfo;
use Nexus\Php\PhpFileParser;
use Nexus\Php\UnparsableFile;
use Nexus\Project\Project;
use Override;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;

/**
 * Makes every public method of a concrete controller an action, standing in for the routes only artisan can list.
 */
final readonly class ControllerActions implements Collector
{
    /**
     * Reads each controller's file with the parser to find the public methods it declares.
     */
    public function __construct(
        private PhpFileParser $parser,
    ) {}

    /**
     * The source the analyzer names in a diagnostic about this collector.
     */
    #[Override]
    public function name(): string
    {
        return 'controller actions';
    }

    /**
     * Never: the controllers are read from their source, which is why the backtest can replay
     * code nobody has reviewed.
     */
    #[Override]
    public function runsProjectCode(): bool
    {
        return false;
    }

    /**
     * Adds an action for every public method that a concrete class whose name ends in
     * Controller declares itself, magic methods aside but `__invoke` included. A controller
     * whose file does not parse adds none.
     */
    #[Override]
    public function collect(AnalysisContext $context): void
    {
        foreach ($context->classes->all() as $class) {
            if ($class->isAbstract || ! str_ends_with($class->name, 'Controller')) {
                continue;
            }

            foreach ($this->publicMethods($context->project, $class) as $method) {
                $context->graph->addNode(new Node(
                    NodeId::action($class->name, $method),
                    NodeKind::Action,
                    "{$class->name}@{$method}",
                    ['class' => $class->name, 'method' => $method, 'in_project' => true],
                    $class->methodLocation($method),
                ));
            }
        }
    }

    /**
     * @return list<string> the public methods the class declares itself, leaving out every
     *                      magic method but `__invoke`
     */
    private function publicMethods(Project $project, ClassInfo $class): array
    {
        try {
            $statements = $this->parser->parse($project->path($class->location->file));
        } catch (UnparsableFile) {
            return [];
        }

        $node = array_find(
            new NodeFinder()->findInstanceOf($statements, Class_::class),
            static fn(Class_ $node): bool => strcasecmp((string) $node->namespacedName, $class->name) === 0,
        );
        $methods = [];

        foreach ($node?->getMethods() ?? [] as $method) {
            $name = $method->name->toString();

            if ($method->isPublic() && (! str_starts_with($name, '__') || $name === '__invoke')) {
                $methods[] = $name;
            }
        }

        return $methods;
    }
}
