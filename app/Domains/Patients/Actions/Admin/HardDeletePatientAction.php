<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Admin;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Patients\Events\PatientHardDeleted;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRelationshipGuardRepository;
use App\Domains\Patients\Support\AdminPatientListCacheInvalidator;
use App\Domains\Storage\Services\R2ObjectCleanupService;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Admin-only permanent account wipe. Force-deletes the patient's `users`
 * row and everything reachable from it across every therapist
 * relationship — not just the relationship the admin clicked into. There
 * is no relationship-scoped variant and no blocking guard; the admin
 * reviews a pre-delete summary instead (see
 * {@see PatientRelationshipGuardRepository::buildHardDeleteSummary()}). Never invoked from
 * the therapist-facing unlink flow.
 */
class HardDeletePatientAction
{
    public function __construct(
        private readonly PatientRelationshipGuardRepository $guardRepository,
        private readonly AuditLogService $auditLogService,
        private readonly R2ObjectCleanupService $objectCleanupService,
    ) {}

    public function execute(int $patientId, int $adminUserId): void
    {
        $actor = User::query()->findOrFail($adminUserId);

        if ($actor->role !== UserRole::Admin) {
            throw new AuthorizationException('Only administrators can permanently delete patients.');
        }

        /** @var array{patientUserId: int, therapistUserIds: list<int>} $deleted */
        $deleted = DB::transaction(function () use ($patientId, $adminUserId): array {
            $patient = Patient::withoutGlobalScopes()
                ->whereKey($patientId)
                ->lockForUpdate()
                ->first();

            if ($patient === null) {
                throw new DomainException('This patient could not be found or has already been deleted.');
            }

            $userId = (int) $patient->user_id;

            $user = User::query()
                ->where('id', $userId)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                throw new DomainException('This patient could not be found or has already been deleted.');
            }

            // Lock every relationship row for this user so a concurrent unlink/create
            // can't race the summary we're about to embed in the audit log.
            Patient::withoutGlobalScopes()
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->get();

            $summary = $this->guardRepository->buildHardDeleteSummary($userId);

            $therapistUserIds = Patient::withoutGlobalScopes()
                ->where('user_id', $userId)
                ->distinct()
                ->pluck('therapist_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->values()
                ->all();

            $this->auditLogService->log(
                AuditAction::PatientHardDeleted,
                $user,
                $adminUserId,
                [
                    'user_id' => $userId,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'phone' => $user->phone,
                    'email' => $user->email,
                ],
                $summary->toArray(),
            );

            // These two only null-on-delete at the FK level; force them gone
            // explicitly rather than leaving orphaned/anonymized rows behind.
            DB::table('appointment_schedules')
                ->whereIn('patient_id', Patient::withoutGlobalScopes()->where('user_id', $userId)->select('id'))
                ->delete();

            DB::table('form_entries')
                ->where('patient_user_id', $userId)
                ->delete();

            $this->cleanupDocumentObjects($user, $adminUserId);

            $user->forceDelete();

            return ['patientUserId' => $userId, 'therapistUserIds' => $therapistUserIds];
        });

        AdminPatientListCacheInvalidator::forget();

        event(new PatientHardDeleted($deleted['patientUserId'], $deleted['therapistUserIds']));
    }

    /**
     * Removes R2 objects reachable from this user across every therapist
     * relationship. Deliberately excludes `exercise_documents` — exercises
     * are therapist-owned library content that other patients' sessions may
     * still reference, so they are counted in the summary but never deleted
     * here (mirrors the "legacy shared" handling in therapist hard-delete).
     */
    private function cleanupDocumentObjects(User $user, ?int $actorId): void
    {
        $userId = (int) $user->id;

        $injuryIds = DB::table('injuries')
            ->where('user_id', $userId)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $sessionIds = DB::table('workout_sessions')
            ->whereIn('injury_id', $injuryIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $rowsByTable = [
            'patient_document' => DB::table('patient_document')
                ->where('user_id', $userId)
                ->get(['id', 'file_path']),
            'injury_documents' => DB::table('injury_documents')
                ->whereIn('injury_id', $injuryIds)
                ->get(['id', 'file_path']),
            'session_documents' => DB::table('session_documents')
                ->whereIn('session_id', $sessionIds)
                ->get(['id', 'file_url']),
        ];

        $pendingDeleteIds = [];
        $paths = [];

        foreach ($rowsByTable as $table => $rows) {
            $pathColumn = $table === 'session_documents' ? 'file_url' : 'file_path';
            $pendingDeleteIds[$table] = [];

            foreach ($rows as $row) {
                $pendingDeleteIds[$table][] = (int) $row->id;
                $storedPath = (string) $row->{$pathColumn};
                $normalizedPath = PatientDocumentStorage::normalizePath($storedPath);

                if ($normalizedPath !== '') {
                    $paths[$normalizedPath] ??= $storedPath;
                }
            }
        }

        foreach ($paths as $storedPath) {
            $this->objectCleanupService->deleteIfUnreferenced(
                storedPath: $storedPath,
                pendingDeleteIds: $pendingDeleteIds,
                sourceType: $user->getMorphClass(),
                sourceId: $userId,
                actorId: $actorId,
            );
        }
    }
}
