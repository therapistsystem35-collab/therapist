<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Actions;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Support\PatientDocumentStorage;
use Illuminate\Support\Facades\DB;

final class DeleteCaseAction
{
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

        foreach ($documents as $document) {
            $filePath = PatientDocumentStorage::normalizePath((string) $document->file_path);

            if ($filePath === '') {
                continue;
            }

            $otherReferences = DB::table('injury_documents')
                ->where('file_path', $filePath)
                ->where('id', '!=', $document->id)
                ->count();

            if ($otherReferences === 0) {
                PatientDocumentStorage::disk()->delete($filePath);

                if ($therapistProfileId !== null && $therapistProfileId > 0 && $document->file_size) {
                    DB::table('therapist_profiles')
                        ->where('id', $therapistProfileId)
                        ->decrement('storage_used_bytes', max(0, (int) $document->file_size));
                }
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
