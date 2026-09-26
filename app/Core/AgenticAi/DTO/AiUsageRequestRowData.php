<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class AiUsageRequestRowData
{
    public function __construct(
        public int $id,
        public string $createdAt,
        public string $createdAtFull,
        public string $therapistName,
        public string $label,
        public string $labelDisplay,
        public string $status,
        public string $statusDisplay,
        public string $model,
        public int $promptTokens,
        public int $completionTokens,
        public int $totalTokens,
        public int $durationMs,
        public string $durationLabel,
    ) {}
}
