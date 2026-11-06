<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use App\Core\Analytics\Support\AnalyticsBuckets;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class AdminAiAnalyticsRepository
{
    public function __construct(
        private readonly AdminTherapistFactsRepository $facts,
    ) {}

    /** @return Collection<int, object{bucket_key: string, success: int, failed: int, tokens: int}> */
    public function series(AnalyticsPeriod $period): Collection
    {
        return $this->requests($period)
            ->selectRaw(AnalyticsBuckets::keySql($period, 'case_agent_brief_requests.created_at').' AS bucket_key')
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'success') AS success")
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'failed') AS failed")
            ->selectRaw('COALESCE(SUM(total_tokens), 0) AS tokens')
            ->groupBy('bucket_key')
            ->get();
    }

    /** @return array{requests: int, failed: int, tokens: int} */
    public function totals(AnalyticsPeriod $period, bool $previous = false): array
    {
        $row = $this->requests($period, $previous)
            ->selectRaw('COUNT(*) AS requests')
            ->selectRaw("COUNT(*) FILTER (WHERE status = 'failed') AS failed")
            ->selectRaw('COALESCE(SUM(total_tokens), 0) AS tokens')
            ->first();

        return [
            'requests' => (int) ($row->requests ?? 0),
            'failed' => (int) ($row->failed ?? 0),
            'tokens' => (int) ($row->tokens ?? 0),
        ];
    }

    /** @return array<int, int> therapist user id => AI requests in the period */
    public function requestsByTherapist(AnalyticsPeriod $period): array
    {
        return $this->requests($period)
            ->groupBy('case_agent_brief_requests.therapist_id')
            ->selectRaw('case_agent_brief_requests.therapist_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'therapist_id')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();
    }

    private function requests(AnalyticsPeriod $period, bool $previous = false): Builder
    {
        $query = DB::table('case_agent_brief_requests')
            ->where('case_agent_brief_requests.created_at', '>=', $previous ? $period->storagePreviousFrom() : $period->storageFrom())
            ->where('case_agent_brief_requests.created_at', '<', $previous ? $period->storagePreviousTo() : $period->storageTo());

        return $this->facts->scopeOwnedFact($query, 'case_agent_brief_requests.therapist_id', $period);
    }
}
