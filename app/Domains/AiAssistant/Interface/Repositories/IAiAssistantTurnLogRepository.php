<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Interface\Repositories;

use App\Domains\AiAssistant\DTO\AiAssistantTurnLogFilterData;
use App\Domains\AiAssistant\DTO\AiAssistantTurnLogSummaryData;
use App\Domains\AiAssistant\DTO\RecordCopilotTurnLogData;
use App\Domains\AiAssistant\Models\AiAssistantTurnLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface IAiAssistantTurnLogRepository
{
    public function create(RecordCopilotTurnLogData $data): AiAssistantTurnLog;

    public function paginate(
        AiAssistantTurnLogFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator;

    public function findById(int $id): ?AiAssistantTurnLog;

    public function summarize(AiAssistantTurnLogFilterData $filters): AiAssistantTurnLogSummaryData;

    /**
     * Daily turn/token buckets between filter dates (caller fills gaps).
     *
     * @return list<array{date: string, turns: int, tokens: int}>
     */
    public function dailyMetrics(AiAssistantTurnLogFilterData $filters): array;

    /**
     * @return list<array{therapist_id: int, turns: int, tokens: int}>
     */
    public function topTherapistsByTurns(AiAssistantTurnLogFilterData $filters, int $limit = 10): array;
}
