<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Repositories;

use App\Core\AgenticAi\DTO\AiUsageFilterData;
use App\Core\AgenticAi\DTO\CaseAgentBriefRequestTrace;
use App\Core\AgenticAi\Enums\CaseAgentBriefRequestStatus;
use App\Core\AgenticAi\Models\CaseAgentBriefRequest;
use App\Core\AgenticAi\Support\AiUsageAdminCache;
use Carbon\CarbonPeriod;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Throwable;

class CaseAgentBriefRequestRepository
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>|null  $response
     */
    public function record(
        CaseAgentBriefRequestTrace $trace,
        string $model,
        CaseAgentBriefRequestStatus $status,
        int $durationMs,
        array $messages,
        ?array $response,
    ): ?CaseAgentBriefRequest {
        $usage = $this->usageFromResponse($response ?? []);

        try {
            return CaseAgentBriefRequest::query()->create([
                'case_agent_brief_id' => $trace->briefId,
                'injury_id' => $trace->injuryId,
                'patient_id' => $trace->patientId,
                'therapist_id' => $trace->therapistId,
                'label' => $trace->label,
                'model' => $model,
                'status' => $status,
                'duration_ms' => max(0, $durationMs),
                'prompt_tokens' => $usage['prompt'],
                'completion_tokens' => $usage['completion'],
                'total_tokens' => $usage['total'],
                'request_messages' => $messages,
                'response_body' => $this->safeResponseBody($response),
                'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('case_agent_brief.request_persist_failed', [
                'brief_id' => $trace->briefId,
                'label' => $trace->label,
                'exception' => $exception::class,
            ]);

            return null;
        } finally {
            AiUsageAdminCache::bump();
        }
    }

    /**
     * @return array{
     *     request_count: int,
     *     success_count: int,
     *     failed_count: int,
     *     prompt_tokens: int,
     *     completion_tokens: int,
     *     total_tokens: int,
     *     therapist_count: int
     * }
     */
    public function summarize(AiUsageFilterData $filter): array
    {
        $row = $this->scopedQuery($filter)
            ->toBase()
            ->selectRaw('COUNT(*) AS request_count')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'success' THEN 1 ELSE 0 END), 0) AS success_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END), 0) AS failed_count")
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) AS prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens), 0) AS completion_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) AS total_tokens')
            ->selectRaw('COUNT(DISTINCT therapist_id) AS therapist_count')
            ->first();

        return [
            'request_count' => (int) ($row->request_count ?? 0),
            'success_count' => (int) ($row->success_count ?? 0),
            'failed_count' => (int) ($row->failed_count ?? 0),
            'prompt_tokens' => (int) ($row->prompt_tokens ?? 0),
            'completion_tokens' => (int) ($row->completion_tokens ?? 0),
            'total_tokens' => (int) ($row->total_tokens ?? 0),
            'therapist_count' => (int) ($row->therapist_count ?? 0),
        ];
    }

    /**
     * @return list<array{bucket_key: string, label: string, prompt_tokens: int, completion_tokens: int, total_tokens: int, request_count: int}>
     */
    public function dailyBuckets(AiUsageFilterData $filter, bool $groupByDay): array
    {
        $format = $groupByDay ? 'YYYY-MM-DD' : 'YYYY-MM';
        $labelFormat = $groupByDay ? 'M j' : 'M Y';

        $rows = $this->scopedQuery($filter)
            ->toBase()
            ->selectRaw("TO_CHAR(created_at, '{$format}') AS bucket_key")
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) AS prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens), 0) AS completion_tokens')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) AS total_tokens')
            ->selectRaw('COUNT(*) AS request_count')
            ->groupBy('bucket_key')
            ->orderBy('bucket_key')
            ->get()
            ->keyBy('bucket_key');

        $period = $groupByDay
            ? CarbonPeriod::create($filter->from->copy()->startOfDay(), '1 day', $filter->to->copy()->startOfDay())
            : CarbonPeriod::create($filter->from->copy()->startOfMonth(), '1 month', $filter->to->copy()->startOfMonth());

        $buckets = [];

        foreach ($period as $date) {
            $key = $groupByDay
                ? $date->format('Y-m-d')
                : $date->format('Y-m');

            $match = $rows->get($key);

            $buckets[] = [
                'bucket_key' => $key,
                'label' => $date->format($labelFormat),
                'prompt_tokens' => (int) ($match->prompt_tokens ?? 0),
                'completion_tokens' => (int) ($match->completion_tokens ?? 0),
                'total_tokens' => (int) ($match->total_tokens ?? 0),
                'request_count' => (int) ($match->request_count ?? 0),
            ];
        }

        return $buckets;
    }

    /**
     * @return list<array{label: string, request_count: int, total_tokens: int}>
     */
    public function labelSplit(AiUsageFilterData $filter): array
    {
        return $this->scopedQuery($filter)
            ->toBase()
            ->select('label')
            ->selectRaw('COUNT(*) AS request_count')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) AS total_tokens')
            ->groupBy('label')
            ->orderBy('label')
            ->get()
            ->map(static fn (object $row): array => [
                'label' => (string) $row->label,
                'request_count' => (int) $row->request_count,
                'total_tokens' => (int) $row->total_tokens,
            ])
            ->all();
    }

    /**
     * @return LengthAwarePaginator<int, CaseAgentBriefRequest>
     */
    public function paginateForAdmin(AiUsageFilterData $filter, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->scopedQuery($filter)
            ->select([
                'id',
                'therapist_id',
                'label',
                'model',
                'status',
                'duration_ms',
                'prompt_tokens',
                'completion_tokens',
                'total_tokens',
                'created_at',
            ])
            ->with(['therapist:id,first_name,middle_name,last_name'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'aiUsagePage', $page);
    }

    public function existsAny(): bool
    {
        return CaseAgentBriefRequest::query()->exists();
    }

    public function hasSuccessfulLabel(int $briefId, string $label): bool
    {
        return CaseAgentBriefRequest::query()
            ->where('case_agent_brief_id', $briefId)
            ->where('label', $label)
            ->where('status', CaseAgentBriefRequestStatus::Success)
            ->exists();
    }

    /**
     * @return Builder<CaseAgentBriefRequest>
     */
    private function scopedQuery(AiUsageFilterData $filter): Builder
    {
        $query = CaseAgentBriefRequest::query()
            ->whereBetween('created_at', [$filter->from, $filter->to]);

        if ($filter->label !== 'all') {
            $query->where('label', $filter->label);
        }

        if ($filter->status !== 'all') {
            $query->where('status', $filter->status);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array{prompt: int, completion: int, total: int}
     */
    private function usageFromResponse(array $json): array
    {
        $usage = is_array($json['usage'] ?? null) ? $json['usage'] : [];
        $prompt = (int) ($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0);
        $completion = (int) ($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0);
        $total = (int) ($usage['total_tokens'] ?? ($prompt + $completion));

        return [
            'prompt' => max(0, $prompt),
            'completion' => max(0, $completion),
            'total' => max(0, $total),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $response
     * @return array<string, mixed>|null
     */
    private function safeResponseBody(?array $response): ?array
    {
        if ($response === null) {
            return null;
        }

        if (is_array($response['answers'] ?? null)) {
            return [
                'model' => $response['model'] ?? null,
                'answers' => $response['answers'],
                'usage' => is_array($response['usage'] ?? null) ? $response['usage'] : [],
                'error' => $response['error'] ?? null,
            ];
        }

        $output = is_array($response['output'] ?? null) ? $response['output'] : [];
        $content = '';
        $toolCalls = [];

        foreach ($output as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (($item['type'] ?? '') === 'function_call') {
                $toolCalls[] = [
                    'call_id' => $item['call_id'] ?? null,
                    'name' => $item['name'] ?? null,
                ];

                continue;
            }

            if (($item['type'] ?? '') !== 'message') {
                continue;
            }

            foreach (is_array($item['content'] ?? null) ? $item['content'] : [] as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'output_text') {
                    $content .= (string) ($part['text'] ?? '');
                }
            }
        }

        return [
            'id' => $response['id'] ?? null,
            'status' => $response['status'] ?? null,
            'content' => $content !== '' ? $content : null,
            'tool_calls' => $toolCalls,
            'usage' => is_array($response['usage'] ?? null) ? $response['usage'] : [],
            'error' => $response['error'] ?? null,
        ];
    }
}
