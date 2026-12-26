<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Models\User;

/**
 * Removes the therapist's profile photo and its files. The initials show again.
 */
final class RemoveTherapistPhotoAction
{
    public function __construct(
        private readonly TherapistPhotoService $photos,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(User $therapist): void
    {
        if (! $this->photos->remove((int) $therapist->id)) {
            return;
        }

        $this->auditLogService->log(AuditAction::TherapistPhotoRemoved, $therapist, actorId: (int) $therapist->id);
    }
}
