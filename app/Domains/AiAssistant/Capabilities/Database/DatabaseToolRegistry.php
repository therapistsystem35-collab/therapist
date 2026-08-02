<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities\Database;

use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use InvalidArgumentException;

final class DatabaseToolRegistry
{
    /** @var array<string, IAiTool> */
    private array $tools = [];

    /**
     * @param  iterable<IAiTool>  $tools
     */
    public function __construct(iterable $tools = [])
    {
        foreach ($tools as $tool) {
            $this->register($tool);
        }
    }

    public function register(IAiTool $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    public function get(string $name): IAiTool
    {
        if (! isset($this->tools[$name])) {
            throw new InvalidArgumentException(sprintf('Unknown database tool [%s].', $name));
        }

        return $this->tools[$name];
    }

    public function has(string $name): bool
    {
        return isset($this->tools[$name]);
    }

    /**
     * @return list<IAiTool>
     */
    public function all(): array
    {
        return array_values($this->tools);
    }

    /**
     * Gemini Interactions `tools` declarations.
     *
     * @return list<array<string, mixed>>
     */
    public function geminiToolDeclarations(): array
    {
        $declarations = [];

        foreach ($this->tools as $tool) {
            $declarations[] = [
                'type' => 'function',
                'name' => $tool->name(),
                'description' => $tool->description(),
                'parameters' => $tool->inputSchema(),
            ];
        }

        return $declarations;
    }
}
