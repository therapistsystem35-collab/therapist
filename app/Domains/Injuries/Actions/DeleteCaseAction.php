<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use Illuminate\Support\Facades\DB;

final class DeleteCaseAction
{
    public function __construct(
        private readonly R2ObjectCleanupService $objectCleanupService,
    ) {}

    public function execute(int $caseId): void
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
            $objectDeleted = $this->objectCleanupService->deleteIfUnreferenced(
                storedPath: $cleanupPath['stored_path'],
                pendingDeleteIds: $pendingDeleteIds,
                sourceType: $injury->getMorphClass(),
                sourceId: (int) $injury->id,
                actorId: auth()->id() !== null ? (int) auth()->id() : null,
            );

            if ($objectDeleted && $therapistProfileId !== null && $therapistProfileId > 0 && $cleanupPath['file_size'] > 0) {
                DB::table('therapist_profiles')
                    ->where('id', $therapistProfileId)
                    ->decrement('storage_used_bytes', $cleanupPath['file_size']);
            }
        }

        if ($therapistProfileId !== null && $therapistProfileId > 0) {
            cache()->forget("therapist:{$therapistProfileId}:storage_used_bytes");
            cache()->forget('admin:storage:stats');
        }

        $injury->documents()->delete();

        $injury->workoutSessions()->each(function ($session): void {
            $session->exercises()->detach();
            $session->delete();
        });

        $injury->delete();
    }
}
