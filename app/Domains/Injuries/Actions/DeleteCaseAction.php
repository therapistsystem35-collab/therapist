<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Storage\Actions\FinalizeDocumentDeletionAction;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Support\Facades\DB;

final class DeleteCaseAction
{
    public function __construct(
        private readonly R2ObjectCleanupService $objectCleanupService,
        private readonly FinalizeDocumentDeletionAction $finalizeDocumentDeletionAction,
    ) {}

    /**
     * One transaction for the whole case: documents, usage ledger, counters, sessions and the
     * case row are deleted together or not at all. R2 objects are deleted only after it commits
     * (R2ObjectCleanupService defers them), so a failure never leaves rows pointing at lost files.
     */
    public function execute(int $caseId): void
    {
        DB::transaction(fn () => $this->deleteCase($caseId));
    }

    private function deleteCase(int $caseId): void
    {
        $injury = Injury::query()
            ->with('patient')
            ->findOrFail($caseId);

        $therapistUserId = $injury->patient !== null
            ? (int) $injury->patient->therapist_id
            : null;

        $therapistProfileId = $therapistUserId !== null
            ? (int) DB::table('therapist_profiles')->where('user_id', $therapistUserId)->value('id')
            : null;

        $documents = $injury->documents()->get(['id', 'file_path', 'file_size']);
        $finalizeRows = $documents
            ->map(static fn ($document): array => [
                'sourceType' => 'injury_document',
                'sourceId' => (int) $document->id,
                'therapistProfileId' => $therapistProfileId,
                'bytes' => (int) ($document->file_size ?? 0),
            ])
            ->values()
            ->all();
        $sessionDocuments = DB::table('session_documents')
            ->join('workout_sessions', 'session_documents.session_id', '=', 'workout_sessions.id')
            ->where('workout_sessions.injury_id', $injury->id)
            ->get(['session_documents.id', 'session_documents.file_url']);
        $pendingDeleteIds = [
            'injury_documents' => $documents->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            'session_documents' => $sessionDocuments->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
        ];
        $cleanupPaths = [];

        foreach ($documents->unique('file_path') as $document) {
            $storedPath = (string) $document->file_path;
            $normalizedPath = PatientDocumentStorage::normalizePath($storedPath);

            if ($normalizedPath !== '') {
                $cleanupPaths[$normalizedPath] = [
                    'stored_path' => $storedPath,
                    'file_size' => (int) ($document->file_size ?? 0),
                ];
            }
        }

        foreach ($sessionDocuments->unique('file_url') as $document) {
            $storedPath = (string) $document->file_url;
            $normalizedPath = PatientDocumentStorage::normalizePath($storedPath);

            if ($normalizedPath !== '') {
                $cleanupPaths[$normalizedPath] ??= [
                    'stored_path' => $storedPath,
                    'file_size' => 0,
                ];
            }
        }

        foreach ($cleanupPaths as $cleanupPath) {
            $this->objectCleanupService->deleteIfUnreferenced(
                storedPath: $cleanupPath['stored_path'],
                pendingDeleteIds: $pendingDeleteIds,
                sourceType: $injury->getMorphClass(),
                sourceId: (int) $injury->id,
                actorId: auth()->id() !== null ? (int) auth()->id() : null,
            );
        }

        $injury->documents()->delete();

        $this->finalizeDocumentDeletionAction->executeMany($finalizeRows);

        $injury->workoutSessions()->each(function ($session): void {
            $session->exercises()->detach();
            $session->delete();
        });

        $injury->delete();
    }
}
