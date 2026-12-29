<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\CaseBriefLimits;

use App\Core\AgenticAi\DTO\CaseAgentBriefLimitRowData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A therapist with an own AI brief limit. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseBriefLimitRowData extends Data
{
    public function __construct(
        public string $id,
        public string $therapistName,
        public string $therapistEmail,
        public int $used,
        public int $requestLimit,
        public string $status,
        public string $statusLabel,
        /** The lowest limit the edit form accepts: what is already used this month, at least 1. */
        public int $minLimit,
    ) {}

    public static function forRow(CaseAgentBriefLimitRowData $row): self
    {
        return new self(
            id: $row->id,
            therapistName: $row->therapistName,
            therapistEmail: $row->therapistEmail,
            used: $row->used,
            requestLimit: $row->requestLimit,
            status: $row->status,
            statusLabel: $row->statusLabel,
            minLimit: max(1, $row->used),
        );
    }
}
