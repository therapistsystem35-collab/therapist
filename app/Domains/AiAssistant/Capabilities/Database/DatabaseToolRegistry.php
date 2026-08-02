<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Capabilities\Database;

use App\Domains\AiAssistant\Enums\ToolDomain;
use App\Domains\AiAssistant\Interface\Tools\IAiTool;
use App\Domains\AiAssistant\Support\ToolDomainManifest;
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
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->tools);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function geminiToolDeclarations(): array
    {
        return $this->declarationsForNames(array_keys($this->tools));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function declarationsFor(ToolDomain $domain): array
    {
        return $this->declarationsForNames(ToolDomainManifest::tools($domain));
    }

    /**
     * @param  list<string>  $names
     * @return list<array<string, mixed>>
     */
    public function declarationsForNames(array $names): array
    {
        $declarations = [];

        foreach ($names as $name) {
            if (! isset($this->tools[$name])) {
                continue;
            }

            $tool = $this->tools[$name];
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
