<?php

declare(strict_types=1);

namespace Nexus\Mcp;

/**
 * What a client is told of a tool: its name, what it does, and the arguments it takes.
 */
final readonly class ToolDefinition
{
    /**
     * @param string $name what the client calls the tool by: letters, digits, `_`, `-` and `.`
     * @param string $title the name people are shown
     * @param string $description what the tool does and when to call it, for the model that
     *                            chooses among the tools
     * @param array<string, array<string, mixed>> $properties the JSON Schema of each argument,
     *                                                        by its name
     * @param list<string> $required the arguments a call must give
     * @param bool $readsOnly whether a call changes nothing, neither in the project nor
     *                        outside it
     */
    public function __construct(
        public string $name,
        public string $title,
        public string $description,
        public array $properties = [],
        public array $required = [],
        public bool $readsOnly = true,
    ) {}

    /**
     * The definition as `tools/list` gives it. The schema of the arguments takes no argument
     * the tool does not name; a tool that is not read-only is said not to destroy anything,
     * and none reaches outside the machine.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'title' => $this->title,
            'description' => $this->description,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) $this->properties,
                'required' => $this->required,
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => $this->readsOnly, 'destructiveHint' => false, 'openWorldHint' => false],
        ];
    }
}
