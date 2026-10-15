<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Repositories;

use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use Illuminate\Database\Eloquent\Builder;

class CaseAgentBriefRepository
{
    public const PENDING_STALE_SECONDS = 240;

    public const HISTORY_LIMIT = 40;

    /**
     * Ownership columns for authorize checks. Omits brief text and the chart snapshot.
     *
     * @var list<string>
     */
    private const IDENTITY_COLUMNS = [
        'id',
        'injury_id',
        'patient_id',
        'therapist_id',
        'status',
    ];

    /**
     * Sheet display columns. Omits brief_markdown and request_context.
     *
     * @var list<string>
     */
    private const SHEET_COLUMNS = [
        'id',
        'injury_id',
        'patient_id',
        'therapist_id',
        'status',
        'step_index',
        'brief_sections',
        'failed_message',
        'has_request_context',
        'preview',
        'updated_at',
        'created_at',
    ];

    /**
     * @var list<string>
     */
    private const POLL_COLUMNS = [
        'id',
        'status',
        'step_index',
        'failed_message',
        'updated_at',
    ];

    /**
     * @var list<string>
     */
    private const SNAPSHOT_COLUMNS = [
        'id',
        'injury_id',
        'patient_id',
        'therapist_id',
        'status',
        'request_context',
        'has_request_context',
    ];

    public function findOwnedForTherapist(int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return $this->currentQuery($injuryId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findOwnedIdentity(int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return $this->currentQuery($injuryId)
            ->select(self::IDENTITY_COLUMNS)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findOwnedForSheet(int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return $this->currentQuery($injuryId)
            ->select(self::SHEET_COLUMNS)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findOwnedProgress(int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return $this->currentQuery($injuryId)
            ->select(self::POLL_COLUMNS)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function findOwnedRequestContext(int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return $this->currentQuery($injuryId)
            ->select(self::SNAPSHOT_COLUMNS)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    /**
     * @return list<CaseAgentBrief>
     */
    public function listHistoryForTherapist(int $injuryId, int $therapistUserId, bool $includeCurrent = false): array
    {
        $statuses = $includeCurrent
            ? [CaseAgentBriefStatus::Archived, CaseAgentBriefStatus::Ready]
            : [CaseAgentBriefStatus::Archived];

        return CaseAgentBrief::query()
            ->select(['id', 'created_at', 'preview', 'status'])
            ->where('injury_id', $injuryId)
            ->where('therapist_id', $therapistUserId)
            ->whereIn('status', $statuses)
            ->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->all();
    }

    public function archive(CaseAgentBrief $brief): CaseAgentBrief
    {
        $preview = trim((string) $brief->preview);

        $brief->update([
            'status' => CaseAgentBriefStatus::Archived,
            'failed_message' => null,
            'preview' => $preview !== ''
                ? $preview
                : $this->previewFromSections(is_array($brief->brief_sections) ? $brief->brief_sections : []),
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

    public function findHistoryOwnedForTherapist(int $briefId, int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return CaseAgentBrief::query()
            ->select(self::SHEET_COLUMNS)
            ->where('id', $briefId)
            ->where('injury_id', $injuryId)
            ->where('therapist_id', $therapistUserId)
            ->whereIn('status', [CaseAgentBriefStatus::Archived, CaseAgentBriefStatus::Ready])
            ->first();
    }

    public function findLatestArchivedForTherapist(int $injuryId, int $therapistUserId): ?CaseAgentBrief
    {
        return CaseAgentBrief::query()
            ->select(self::SHEET_COLUMNS)
            ->where('injury_id', $injuryId)
            ->where('therapist_id', $therapistUserId)
            ->where('status', CaseAgentBriefStatus::Archived)
            ->orderByDesc('id')
            ->first();
    }

    public function createPending(int $injuryId, int $patientId, int $therapistUserId): CaseAgentBrief
    {
        return CaseAgentBrief::query()->create([
            'injury_id' => $injuryId,
            'patient_id' => $patientId,
            'therapist_id' => $therapistUserId,
            'status' => CaseAgentBriefStatus::Pending,
            'step_index' => 0,
            'failed_message' => null,
        ]);
    }

    public function markPending(CaseAgentBrief $brief): CaseAgentBrief
    {
        $brief->update([
            'status' => CaseAgentBriefStatus::Pending,
            'step_index' => 0,
            'failed_message' => null,
        ]);

        return $brief->fresh() ?? $brief;
    }

    public function markStep(CaseAgentBrief $brief, int $step): void
    {
        $step = max(0, min(5, $step));

        CaseAgentBrief::query()
            ->where('id', $brief->id)
            ->where('status', CaseAgentBriefStatus::Pending)
            ->where('step_index', '<', $step)
            ->update([
                'step_index' => $step,
                'updated_at' => now(),
            ]);

        $brief->step_index = max((int) $brief->step_index, $step);
    }

    /**
     * @param  list<string>  $selectedDocumentNames
     * @param  array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}|list<array{heading: string, body: string}>  $sections
     * @param  array<string, mixed>  $requestContext
     */
    public function markReady(
        CaseAgentBrief $brief,
        array $selectedDocumentNames,
        string $markdown,
        array $sections,
        array $requestContext = [],
    ): CaseAgentBrief {
        $brief->update([
            'status' => CaseAgentBriefStatus::Ready,
            'attached_document_names' => $selectedDocumentNames,
            'request1_tool_calls' => $selectedDocumentNames,
            'brief_markdown' => $markdown,
            'brief_sections' => $sections,
            'request_context' => $requestContext,
            'has_request_context' => $requestContext !== [],
            'preview' => $this->previewFromSections($sections),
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
     * @param  array{en?: list<array{heading?: string, body?: string}>, ar?: list<array{heading?: string, body?: string}>}|list<array{heading?: string, body?: string}>  $sections
     */
    private function previewFromSections(array $sections): string
    {
        $cards = is_array($sections['en'] ?? null) ? $sections['en'] : [];

        if ($cards === [] && is_array($sections['ar'] ?? null)) {
            $cards = $sections['ar'];
        }

        if ($cards === [] && array_is_list($sections)) {
            $cards = $sections;
        }

        $first = is_array($cards[0] ?? null) ? $cards[0] : [];
        $preview = trim((string) ($first['body'] ?? $first['heading'] ?? 'Previous brief'));

        return mb_strlen($preview) > 90 ? mb_substr($preview, 0, 87).'…' : ($preview !== '' ? $preview : 'Previous brief');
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
