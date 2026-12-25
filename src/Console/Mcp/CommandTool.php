<?php

declare(strict_types=1);

namespace Nexus\Console\Mcp;

use Closure;
use JsonException;
use Nexus\Mcp\Arguments;
use Nexus\Mcp\Json;
use Nexus\Mcp\Tool;
use Nexus\Mcp\ToolDefinition;
use Nexus\Mcp\ToolResult;
use Override;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;

/**
 * A tool that runs a command of Nexus as a person would, with `--format=json`, and gives its
 * report as the result, so a coding agent is told exactly what the command tells. What a
 * command refuses a tool refuses for the same reason, in the words an agent knows: its tools
 * and their arguments, which take the place of the options of the command line.
 */
final readonly class CommandTool implements Tool
{
    /**
     * What the errors of the commands call an option, and what an agent has in its place.
     */
    private const array WORDS = [
        '`graph --find`' => 'nexus_graph_find',
        '--find' => 'nexus_graph_find',
        'The --kind option' => 'The argument "kind"',
        'with --coverage, for example --coverage=build/coverage-xml' => 'in "coverage", for example "build/coverage-xml"',
    ];

    /**
     * @param Command $command the command the tool runs
     * @param Closure(Arguments): array<string, mixed> $input turns the arguments of a call
     *                                                       into the options of the command
     * @param array<string, mixed> $fixed what every run of the command is given: the project,
     *                                    and the options the server was started with
     */
    public function __construct(
        private ToolDefinition $definition,
        private Command $command,
        private Closure $input,
        private array $fixed,
    ) {}

    /**
     * The definition the tool was given.
     */
    #[Override]
    public function definition(): ToolDefinition
    {
        return $this->definition;
    }

    /**
     * Runs the command and gives the JSON it printed. A command that printed no report failed:
     * the result is then what it wrote on its error output. The exit code alone tells no
     * failure, as `check` exits with 1 when it has findings to report.
     */
    #[Override]
    public function call(array $arguments): ToolResult
    {
        $options = ($this->input)(Arguments::of($arguments, array_keys($this->definition->properties)));
        $output = new CapturedOutput();
        // An option left out is not given at all: a command takes no option without its value.
        $given = array_filter([...$this->fixed, ...$options], static fn(mixed $value): bool => $value !== null && $value !== [] && $value !== false);
        $input = new ArrayInput([...$given, '--format' => 'json']);
        $input->setInteractive(false);
        $this->command->run($input, $output);

        try {
            $report = Json::decode($output->fetch());
        } catch (JsonException) {
            $report = null;
        }

        return is_array($report) && ! array_is_list($report) ? ToolResult::of($report) : ToolResult::failed($this->failure($output->errors()));
    }

    /**
     * Why the command printed no report: the error it wrote, on one line, without the frame a
     * terminal shows it in and in the words of the tools.
     */
    private function failure(string $errors): string
    {
        $reason = trim((string) preg_replace('/\s+/', ' ', str_replace('[ERROR]', '', $errors)));

        return $reason === '' ? "The command {$this->command->getName()} printed no report." : strtr($reason, self::WORDS);
    }
}
