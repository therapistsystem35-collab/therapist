<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class RevokeGuardianAccessAction
{
    public const string REASON_ACCOUNT_CLAIMED = 'account_claimed';

    public const string REASON_PHONE_TRANSFER = 'phone_transfer';

    public function __construct(
        private readonly RevokeUserSessionsAction $revokeUserSessionsAction,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function executeForPatientUser(
        User $patientUser,
        int $actorUserId,
        string $reason = self::REASON_ACCOUNT_CLAIMED,
        AuditAction $auditAction = AuditAction::PatientGuardianAccessEndedOnClaim,
        ?Carbon $revokedAt = null,
    ): int {
        $patientIds = Patient::query()
            ->where('user_id', $patientUser->id)
            ->pluck('id');

        if ($patientIds->isEmpty()) {
            return 0;
        }

        return $this->revokeLinks(
            GuardianPatient::query()
                ->active()
                ->with(['patient', 'guardianUser'])
                ->whereIn('patient_id', $patientIds)
                ->get(),
            $actorUserId,
            $reason,
            $auditAction,
            $revokedAt,
            $patientUser,
        );
    }

    public function executeForLink(
        GuardianPatient $link,
        int $actorUserId,
        string $reason,
        AuditAction $auditAction,
        ?Carbon $revokedAt = null,
        array $extraNewValues = [],
    ): int {
        return $this->revokeLink(
            $link->loadMissing(['patient', 'guardianUser']),
            $actorUserId,
            $reason,
            $auditAction,
            $revokedAt,
            $extraNewValues,
        );
    }

    /**
     * @param  Collection<int, GuardianPatient>  $links
     */
    private function revokeLinks(
        Collection $links,
        int $actorUserId,
        string $reason,
        AuditAction $auditAction,
        ?Carbon $revokedAt,
        ?Model $auditTarget = null,
    ): int {
        $revoked = 0;

        foreach ($links as $link) {
            $revoked += $this->revokeLink($link, $actorUserId, $reason, $auditAction, $revokedAt, [], $auditTarget);
        }

        return $revoked;
    }

    private function revokeLink(
        GuardianPatient $link,
        int $actorUserId,
        string $reason,
        AuditAction $auditAction,
        ?Carbon $revokedAt,
        array $extraNewValues = [],
        ?Model $auditTarget = null,
    ): int {
        if ($link->isRevoked()) {
            return 0;
        }

        $guardian = $link->guardianUser;
        $revokedSessionCount = $guardian instanceof User
            ? $this->revokeUserSessionsAction->execute($guardian, rotateRememberToken: true)
            : 0;

        $revokedAt ??= now();

        $before = [
            'guardian_user_id' => (int) $link->guardian_user_id,
            'patient_id' => (int) $link->patient_id,
            'relationship' => $link->relationship,
            'revoked_at' => null,
            'revoked_by_user_id' => null,
            'revocation_reason' => null,
        ];

        $link->markRevoked($actorUserId, $reason, $revokedAt);

        $this->auditLogService->log(
            $auditAction,
            $auditTarget ?? $link->patient,
            $actorUserId,
            $before,
            array_merge([
                'revoked_at' => $revokedAt->toIso8601String(),
                'revoked_by_user_id' => $actorUserId,
                'revocation_reason' => $reason,
                'revoked_session_count' => $revokedSessionCount,
            ], $extraNewValues),
        );

        return 1;
    }
}
