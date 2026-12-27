<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\AiUsage;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One AI request in the log. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AiUsageRequestData extends Data
{
    public function __construct(
        public string $id,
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

    /** @param  array<string, int|string>  $row  AiUsageAdminService request row */
    public static function forRow(array $row): self
    {
        $id = (int) ($row['id'] ?? 0);

        return new self(
            id: $id > 0 ? EncryptedId::encode($id) : '',
            createdAt: (string) $row['created_at'],
            createdAtFull: (string) $row['created_at_full'],
            therapistName: (string) $row['therapist_name'],
            label: (string) $row['label'],
            labelDisplay: (string) $row['label_display'],
            status: (string) $row['status'],
            statusDisplay: (string) $row['status_display'],
            model: (string) $row['model'],
            promptTokens: (int) $row['prompt_tokens'],
            completionTokens: (int) $row['completion_tokens'],
            totalTokens: (int) $row['total_tokens'],
            durationMs: (int) $row['duration_ms'],
            durationLabel: (string) $row['duration_label'],
        );
    }
}
