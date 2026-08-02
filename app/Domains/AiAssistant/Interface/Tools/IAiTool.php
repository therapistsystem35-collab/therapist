<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Interface\Tools;

use App\Domains\AiAssistant\DTO\ToolExecutionContext;

interface IAiTool
{
    public function name(): string;

    /**
     * JSON Schema object for tool arguments (Gemini `parameters`).
     *
     * @return array<string, mixed>
     */
    public function inputSchema(): array;

    /**
     * Human description for the model.
     */
    public function description(): string;

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>
     */
    public function execute(array $args, ToolExecutionContext $ctx): array;
}
