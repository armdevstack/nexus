<?php

declare(strict_types=1);

namespace Nexus\Console\Command;

use Nexus\Analysis\AnalysisResult;
use Nexus\Analysis\Analyzer;
use Nexus\Console\Report\GraphReport;
use Nexus\Console\TerminalText;
use Nexus\Graph\Node;
use Nexus\Graph\NodeKind;
use Nexus\Graph\NodeSearch;
use Nexus\Project\InvalidProject;
use Nexus\Project\ProjectLoader;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The `graph` command: builds the graph of the project as `analyze` does, without writing the
 * index, and answers a question about it: which nodes a text or a kind finds, or what one node
 * is and which edges leave it and arrive at it.
 */
#[AsCommand(name: 'graph', description: 'Search the graph of a Laravel project, or show a node and its edges')]
final class GraphCommand extends Command
{
    /**
     * @param array<string, GraphReport> $reports keyed by the --format value that selects them
     */
    public function __construct(
        private readonly ProjectLoader $loader,
        private readonly Analyzer $analyzer,
        private readonly NodeSearch $search,
        private readonly array $reports,
    ) {
        parent::__construct();
    }

    /**
     * Takes what `analyze` takes to build the graph, and --find, --kind and --node to ask it.
     */
    #[Override]
    protected function configure(): void
    {
        ProjectOptions::addTo($this, array_keys($this->reports));
        $this->addOption('find', null, InputOption::VALUE_REQUIRED, 'List the nodes whose id holds this text, in any case');
        $this->addOption('kind', null, InputOption::VALUE_REQUIRED, 'Only nodes of this kind: ' . implode(', ', self::kinds()));
        $this->addOption('node', null, InputOption::VALUE_REQUIRED, 'Show this node and its edges: an id such as table:posts, or a name such as posts or App\Models\Post');
    }

    /**
     * Builds the graph and prints the answer. Exits with 0; 1 when the project cannot be read
     * or --node names no node, or more than one; 2 for an option it cannot use. Errors go to
     * standard error.
     */
    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $report = ProjectOptions::report($input, $this->reports, $io);
        $question = $this->question($input);

        if ($report === null) {
            return self::INVALID;
        }

        if (is_string($question)) {
            $io->getErrorStyle()->error($question);

            return self::INVALID;
        }

        try {
            $project = ProjectOptions::project($input, $this->loader);
        } catch (InvalidProject $exception) {
            $io->getErrorStyle()->error(TerminalText::visible($exception->getMessage()));

            return self::FAILURE;
        }

        return $this->answer($question, ProjectOptions::analyzer($input, $this->analyzer)->analyze($project), $report, $io);
    }

    /**
     * @return list<string> the kinds of nodes, as --kind takes them
     */
    private static function kinds(): array
    {
        return array_map(static fn(NodeKind $kind): string => $kind->value, NodeKind::cases());
    }

    /**
     * What the options ask: the node to show, the text to find and the kind to keep to.
     *
     * @return array{node: string|null, find: string, kind: NodeKind|null}|string the question,
     *                                                                            or why the options ask none
     */
    private function question(InputInterface $input): array|string
    {
        $node = ProjectOptions::string($input, 'node');
        $find = ProjectOptions::string($input, 'find');
        $named = ProjectOptions::string($input, 'kind');
        $kind = $named === null ? null : NodeKind::tryFrom($named);

        return match (true) {
            $named !== null && $kind === null => 'The --kind option must be one of ' . implode(', ', self::kinds()) . '.',
            $node !== null && $find !== null => 'Give --node to show a node or --find to search, not both.',
            $node === null && $find === null && $kind === null => 'Ask the graph something: --find=<text> or --kind=<kind> lists nodes, --node=<node> shows one.',
            default => ['node' => $node, 'find' => $find ?? '', 'kind' => $kind],
        };
    }

    /**
     * @param array{node: string|null, find: string, kind: NodeKind|null} $question
     */
    private function answer(array $question, AnalysisResult $analysis, GraphReport $report, SymfonyStyle $io): int
    {
        $graph = $analysis->graph;

        if ($question['node'] === null) {
            $report->found($analysis, $this->search->find($graph, $question['find'], $question['kind']), $io);

            return self::SUCCESS;
        }

        $named = $this->search->named($graph, $question['node'], $question['kind']);

        if (count($named) !== 1) {
            $io->getErrorStyle()->error(TerminalText::visible($this->unclear($question['node'], $named)));

            return self::FAILURE;
        }

        $report->shown($analysis, $named[0], $graph->edgesFrom($named[0]->id), $graph->edgesTo($named[0]->id), $io);

        return self::SUCCESS;
    }

    /**
     * Why a name shows no node: no node has it, or several do.
     *
     * @param list<Node> $named the nodes the name stands for
     */
    private function unclear(string $name, array $named): string
    {
        $ids = implode(', ', array_map(static fn(Node $node): string => $node->id->value, $named));

        return $named === []
            ? "The graph has no node {$name}. Search for one with --find."
            : "{$name} names " . count($named) . " nodes: {$ids}. Name one by its id.";
    }
}
