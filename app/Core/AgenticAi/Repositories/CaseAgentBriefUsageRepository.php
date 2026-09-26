<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Repositories;

use App\Core\AgenticAi\DTO\CaseAgentBriefUsageSnapshot;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitReachedException;
use App\Core\AgenticAi\Models\CaseAgentBriefUsage;
use Illuminate\Support\Facades\DB;

class CaseAgentBriefUsageRepository
{
    public function snapshot(int $therapistUserId): CaseAgentBriefUsageSnapshot
    {
        $used = (int) (CaseAgentBriefUsage::query()
            ->where('therapist_id', $therapistUserId)
            ->value('used_count') ?? 0);

        return $this->toSnapshot($used, $this->limit());
    }

    public function consume(int $therapistUserId): CaseAgentBriefUsageSnapshot
    {
        return DB::transaction(function () use ($therapistUserId): CaseAgentBriefUsageSnapshot {
            CaseAgentBriefUsage::query()->firstOrCreate(
                ['therapist_id' => $therapistUserId],
                ['used_count' => 0],
            );

            $row = CaseAgentBriefUsage::query()
                ->where('therapist_id', $therapistUserId)
                ->lockForUpdate()
                ->firstOrFail();

            $limit = $this->limit();

            if ((int) $row->used_count >= $limit) {
                throw new CaseAgentBriefLimitReachedException($limit);
            }

            $row->forceFill([
                'used_count' => (int) $row->used_count + 1,
            ])->save();

            return $this->toSnapshot((int) $row->used_count, $limit);
        });
    }

    public function limit(): int
    {
        return max(1, (int) config('services.openai.brief_request_limit', 20));
    }

    private function toSnapshot(int $used, int $limit): CaseAgentBriefUsageSnapshot
    {
        $clamped = max(0, $used);

        return new CaseAgentBriefUsageSnapshot(
            used: $clamped,
            limit: $limit,
            remaining: max(0, $limit - $clamped),
            percent: $limit > 0 ? min(100, (int) round(($clamped / $limit) * 100)) : 0,
        );
    }
}
