<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Repositories;

use App\Domains\AiAssistant\DTO\AiAssistantTurnLogFilterData;
use App\Domains\AiAssistant\DTO\AiAssistantTurnLogSummaryData;
use App\Domains\AiAssistant\DTO\RecordCopilotTurnLogData;
use App\Domains\AiAssistant\Interface\Repositories\IAiAssistantTurnLogRepository;
use App\Domains\AiAssistant\Models\AiAssistantTurnLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class AiAssistantTurnLogRepository implements IAiAssistantTurnLogRepository
{
    public function create(RecordCopilotTurnLogData $data): AiAssistantTurnLog
    {
        return AiAssistantTurnLog::query()->create([
            'chat_session_id' => $data->chatSessionId,
            'therapist_id' => $data->therapistId,
            'prompt' => $data->prompt,
            'response' => $data->response,
            'prompt_tokens' => $data->promptTokens,
            'response_tokens' => $data->responseTokens,
            'total_tokens' => $data->totalTokens,
            'duration_ms' => $data->durationMs,
            'tool_domain' => $data->toolDomain,
            'tools_loaded' => $data->toolsLoaded,
            'llm_calls' => $data->llmCalls,
            'tool_profile' => $data->toolProfile,
            'tool_schema_tokens' => $data->toolSchemaTokens,
            'tool_result_tokens' => $data->toolResultTokens,
            'response_strategy' => $data->responseStrategy,
            'created_at' => Carbon::now(),
        ]);
    }

    public function paginate(
        AiAssistantTurnLogFilterData $filters,
        int $perPage,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->filteredQuery($filters)
            ->orderByDesc('id')
            ->paginate(
                perPage: $perPage,
                pageName: 'copilotUsagePage',
                page: $page,
            );
    }

    public function findById(int $id): ?AiAssistantTurnLog
    {
        return AiAssistantTurnLog::query()->find($id);
    }

    public function summarize(AiAssistantTurnLogFilterData $filters): AiAssistantTurnLogSummaryData
    {
        $row = $this->filteredQuery($filters)
            ->selectRaw('COUNT(*) as total_turns')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as total_tokens')
            ->selectRaw('COUNT(DISTINCT chat_session_id) as unique_sessions')
            ->selectRaw('COUNT(DISTINCT therapist_id) as unique_therapists')
            ->selectRaw('COALESCE(AVG(duration_ms), 0) as avg_duration_ms')
            ->first();

        return new AiAssistantTurnLogSummaryData(
            totalTurns: (int) ($row?->total_turns ?? 0),
            totalTokens: (int) ($row?->total_tokens ?? 0),
            uniqueSessions: (int) ($row?->unique_sessions ?? 0),
            uniqueTherapists: (int) ($row?->unique_therapists ?? 0),
            avgDurationMs: (int) round((float) ($row?->avg_duration_ms ?? 0)),
        );
    }

    public function dailyMetrics(AiAssistantTurnLogFilterData $filters): array
    {
        $rows = $this->filteredQuery($filters)
            ->selectRaw("TO_CHAR(created_at::date, 'YYYY-MM-DD') as day")
            ->selectRaw('COUNT(*) as turns')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as tokens')
            ->groupByRaw('created_at::date')
            ->orderByRaw('created_at::date asc')
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'date' => (string) $row->day,
                'turns' => (int) $row->turns,
                'tokens' => (int) $row->tokens,
            ];
        }

        return $out;
    }

    public function topTherapistsByTurns(AiAssistantTurnLogFilterData $filters, int $limit = 10): array
    {
        $limit = max(1, min(25, $limit));

        $rows = $this->filteredQuery($filters)
            ->select('therapist_id')
            ->selectRaw('COUNT(*) as turns')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) as tokens')
            ->groupBy('therapist_id')
            ->orderByDesc('turns')
            ->orderBy('therapist_id')
            ->limit($limit)
            ->get();

        $out = [];

        foreach ($rows as $row) {
            $out[] = [
                'therapist_id' => (int) $row->therapist_id,
                'turns' => (int) $row->turns,
                'tokens' => (int) $row->tokens,
            ];
        }

        return $out;
    }

    private function filteredQuery(AiAssistantTurnLogFilterData $filters): Builder
    {
        $query = AiAssistantTurnLog::query();

        $search = trim($filters->search);

        if ($search !== '') {
            if (ctype_digit($search)) {
                $query->where('therapist_id', (int) $search);
            } else {
                $query->whereRaw('LOWER(chat_session_id::text) LIKE LOWER(?)', ['%'.$search.'%']);
            }
        }

        if ($filters->dateFrom !== null && $filters->dateTo !== null) {
            $query->whereBetween('created_at', [
                $filters->dateFrom,
                $filters->dateTo,
            ]);
        }

        return $query;
    }
}
