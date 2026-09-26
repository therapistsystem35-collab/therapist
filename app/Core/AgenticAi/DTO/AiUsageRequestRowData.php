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

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->createdAt,
            'created_at_full' => $this->createdAtFull,
            'therapist_name' => $this->therapistName,
            'label' => $this->label,
            'label_display' => $this->labelDisplay,
            'status' => $this->status,
            'status_display' => $this->statusDisplay,
            'model' => $this->model,
            'prompt_tokens' => $this->promptTokens,
            'completion_tokens' => $this->completionTokens,
            'total_tokens' => $this->totalTokens,
            'duration_ms' => $this->durationMs,
            'duration_label' => $this->durationLabel,
        ];
    }
}
