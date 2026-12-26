<?php

declare(strict_types=1);

namespace App\Domains\Patients\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Patients\Enums\PatientIdentityEditBasis;
use App\Domains\Users\Models\User;

/**
 * One `patient.identity_field_updated` row per changed field: field name, actor role
 * and basis. Values are never stored (address is encrypted at rest; audit is not).
 */
final class PatientIdentityAuditService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * @param  array<string, PatientIdentityEditBasis>  $basisByChangedField
     */
    public function logFieldChanges(User $user, array $basisByChangedField, ?int $actorUserId, string $actorRole): void
    {
        foreach ($basisByChangedField as $field => $basis) {
            $this->auditLogService->log(
                AuditAction::PatientIdentityFieldUpdated,
                $user,
                $actorUserId,
                [],
                [
                    'field' => $field,
                    'actor_role' => $actorRole,
                    'basis' => $basis->value,
                ],
            );
        }
    }
}
