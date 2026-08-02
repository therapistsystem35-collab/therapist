<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

final readonly class ToolCallData
{
    /**
     * @param  array<string, mixed>  $arguments
     */
    public function __construct(
        public string $id,
        public string $name,
        public array $arguments,
    ) {}
}
