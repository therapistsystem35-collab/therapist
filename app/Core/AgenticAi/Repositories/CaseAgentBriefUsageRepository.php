<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Repositories;

use App\Core\AgenticAi\DTO\CaseAgentBriefUsageSnapshot;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefLimitReachedException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefNotEnabledException;
use App\Core\AgenticAi\Models\CaseAgentBriefUsage;
use Illuminate\Support\Facades\DB;

class CaseAgentBriefUsageRepository
{
    public function __construct(
        private readonly CaseAgentBriefLimitRepository $limitRepository,
    ) {}

    public function snapshot(int $therapistUserId): CaseAgentBriefUsageSnapshot
    {
        $used = $this->usedCount($therapistUserId);
        $access = $this->limitRepository->findActiveForTherapist($therapistUserId);

        if ($access === null) {
            return $this->toSnapshot($used, 0, enabled: false);
        }

        return $this->toSnapshot($used, (int) $access->request_limit, enabled: true);
    }

    public function isEnabled(int $therapistUserId): bool
    {
        return $this->limitRepository->findActiveForTherapist($therapistUserId) !== null;
    }

    public function usedCount(int $therapistUserId): int
    {
        return (int) (CaseAgentBriefUsage::query()
            ->where('therapist_id', $therapistUserId)
            ->value('used_count') ?? 0);
    }

    public function consume(int $therapistUserId): CaseAgentBriefUsageSnapshot
    {
        return DB::transaction(function () use ($therapistUserId): CaseAgentBriefUsageSnapshot {
            $access = $this->limitRepository->findActiveForTherapist($therapistUserId);

            if ($access === null) {
                throw new CaseAgentBriefNotEnabledException;
            }

            CaseAgentBriefUsage::query()->firstOrCreate(
                ['therapist_id' => $therapistUserId],
                ['used_count' => 0],
            );

            $row = CaseAgentBriefUsage::query()
                ->where('therapist_id', $therapistUserId)
                ->lockForUpdate()
                ->firstOrFail();

            $limit = (int) $access->request_limit;

            if ((int) $row->used_count >= $limit) {
                throw new CaseAgentBriefLimitReachedException($limit);
            }

            $row->forceFill([
                'used_count' => (int) $row->used_count + 1,
            ])->save();

            return $this->toSnapshot((int) $row->used_count, $limit, enabled: true);
        });
    }

    public function defaultLimit(): int
    {
        return max(1, (int) config('services.openai.brief_request_limit', 40));
    }

    private function toSnapshot(int $used, int $limit, bool $enabled): CaseAgentBriefUsageSnapshot
    {
        $clamped = max(0, $used);
        $safeLimit = max(0, $limit);

        return new CaseAgentBriefUsageSnapshot(
            used: $clamped,
            limit: $safeLimit,
            remaining: $enabled ? max(0, $safeLimit - $clamped) : 0,
            percent: $enabled && $safeLimit > 0 ? min(100, (int) round(($clamped / $safeLimit) * 100)) : 0,
            enabled: $enabled,
        );
    }
}
