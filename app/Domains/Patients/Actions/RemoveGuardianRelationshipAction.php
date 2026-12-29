<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Patients\DTO\RemoveGuardianRelationshipData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Symfony\Component\HttpFoundation\Response;

final class RemoveGuardianRelationshipAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(RemoveGuardianRelationshipData $data): void
    {
        $link = GuardianPatient::query()
            ->active()
            ->with('patient')
            ->findOrFail($data->guardianPatientId);

        $actor = User::query()->findOrFail($data->actorUserId);

        $authorized = match ($actor->role) {
            UserRole::Admin => true,
            UserRole::Patient => (int) $link->guardian_user_id === $data->actorUserId,
            default => false,
        };

        abort_unless($authorized, Response::HTTP_FORBIDDEN);

        $before = [
            'guardian_user_id' => (int) $link->guardian_user_id,
            'patient_id' => (int) $link->patient_id,
            'relationship' => $link->relationship,
        ];

        $this->auditLogService->log(
            AuditAction::PatientGuardianRelationshipRemoved,
            $link->patient,
            $data->actorUserId,
            $before,
            [],
        );

        $link->delete();
    }
}
