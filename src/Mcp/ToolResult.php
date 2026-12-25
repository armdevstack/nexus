<?php

declare(strict_types=1);

namespace Nexus\Mcp;

/**
 * What a call of a tool gives the client: data, or why the tool could not give any.
 */
final readonly class ToolResult
{
    /**
     * @param array<array-key, mixed>|null $structured the data, an object by its keys; null for a
     *                                                failure
     * @param string $text the data as JSON, or the failure in words
     */
    private function __construct(
        public ?array $structured,
        public string $text,
        public bool $isError,
    ) {}

    /**
     * The data a tool found, which the client gets both as it is and as JSON text.
     *
     * @param array<array-key, mixed> $data an object by its keys
     */
    public static function of(array $data): self
    {
        return new self($data, Json::encode($data), false);
    }

    /**
     * A call that gave no data, with the reason in words the model can act on, such as an
     * argument to correct.
     */
    public static function failed(string $reason): self
    {
        return new self(null, $reason, true);
    }

    /**
     * The result as `tools/call` gives it: the text in one content block, and the data beside
     * it when there is any.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $result = ['content' => [['type' => 'text', 'text' => $this->text]], 'isError' => $this->isError];

        return $this->structured === null ? $result : [...$result, 'structuredContent' => (object) $this->structured];
    }
}
