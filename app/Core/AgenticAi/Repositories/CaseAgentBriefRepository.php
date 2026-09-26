<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Repositories;

use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use Illuminate\Database\Eloquent\Builder;

class CaseAgentBriefRepository
{
    public const PENDING_STALE_SECONDS = 240;

    public function findOwnedForTherapist(int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return $this->currentQuery($injuryId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    /**
     * @return list<CaseAgentBrief>
     */
    public function listArchivedForTherapist(int $injuryId, int $therapistUserId): array
    {
        return CaseAgentBrief::query()
            ->where('injury_id', $injuryId)
            ->where('therapist_id', $therapistUserId)
            ->where('status', CaseAgentBriefStatus::Archived)
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    public function archive(CaseAgentBrief $brief): CaseAgentBrief
    {
        $brief->update([
            'status' => CaseAgentBriefStatus::Archived,
            'failed_message' => null,
        ]);

        return $brief->fresh() ?? $brief;
    }

    public function discard(CaseAgentBrief $brief): CaseAgentBrief
    {
        $brief->update([
            'status' => CaseAgentBriefStatus::Discarded,
        ]);

        return $brief->fresh() ?? $brief;
    }

    public function findArchivedOwnedForTherapist(int $briefId, int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return CaseAgentBrief::query()
            ->where('id', $briefId)
            ->where('injury_id', $injuryId)
            ->where('therapist_id', $therapistUserId)
            ->where('status', CaseAgentBriefStatus::Archived)
            ->first();
    }

    public function createPending(int $injuryId, int $patientId, int $therapistUserId): CaseAgentBrief
    {
        return CaseAgentBrief::query()->create([
            'injury_id' => $injuryId,
            'patient_id' => $patientId,
            'therapist_id' => $therapistUserId,
            'status' => CaseAgentBriefStatus::Pending,
            'failed_message' => null,
        ]);
    }

    public function markPending(CaseAgentBrief $brief): CaseAgentBrief
    {
        $brief->update([
            'status' => CaseAgentBriefStatus::Pending,
            'failed_message' => null,
        ]);

        return $brief->fresh() ?? $brief;
    }

    /**
     * @param  list<string>  $attachedDocumentNames
     * @param  list<array<string, mixed>>  $toolCalls
     * @param  array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}|list<array{heading: string, body: string}>  $sections
     * @param  array<string, mixed>  $requestContext
     */
    public function markReady(
        CaseAgentBrief $brief,
        array $attachedDocumentNames,
        array $toolCalls,
        string $markdown,
        array $sections,
        array $requestContext = [],
    ): CaseAgentBrief {
        $brief->update([
            'status' => CaseAgentBriefStatus::Ready,
            'attached_document_names' => $attachedDocumentNames,
            'request1_tool_calls' => $toolCalls,
            'brief_markdown' => $markdown,
            'brief_sections' => $sections,
            'request_context' => $requestContext,
            'failed_message' => null,
        ]);

        return $brief->fresh() ?? $brief;
    }

    public function markFailed(CaseAgentBrief $brief, string $message): CaseAgentBrief
    {
        $brief->update([
            'status' => CaseAgentBriefStatus::Failed,
            'failed_message' => $message,
        ]);

        return $brief->fresh() ?? $brief;
    }

    public function isPendingStale(CaseAgentBrief $brief): bool
    {
        if ($brief->status !== CaseAgentBriefStatus::Pending) {
            return false;
        }

        $updatedAt = $brief->updated_at;

        if ($updatedAt === null) {
            return false;
        }

        return $updatedAt->lte(now()->subSeconds(self::PENDING_STALE_SECONDS));
    }

    public function expireStalePending(CaseAgentBrief $brief): CaseAgentBrief
    {
        if (! $this->isPendingStale($brief)) {
            return $brief;
        }

        return $this->markFailed($brief, 'The case brief timed out. Try again.');
    }

    /**
     * @return Builder<CaseAgentBrief>
     */
    private function currentQuery(int $injuryId): Builder
    {
        return CaseAgentBrief::query()
            ->where('injury_id', $injuryId)
            ->whereIn('status', [
                CaseAgentBriefStatus::Pending,
                CaseAgentBriefStatus::Ready,
                CaseAgentBriefStatus::Failed,
            ])
            ->orderByDesc('id');
    }
}
