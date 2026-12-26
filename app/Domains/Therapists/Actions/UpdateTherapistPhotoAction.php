<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Therapists\Services\TherapistPhotoService;
use App\Domains\Users\Models\User;

/**
 * Sets the therapist's optional profile photo (Profile settings). Shown on the booking pages, the
 * manage page and as the panel avatar.
 */
final class UpdateTherapistPhotoAction
{
    public function __construct(
        private readonly TherapistPhotoService $photos,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(User $therapist, string $bytes): void
    {
        $version = $this->photos->store((int) $therapist->id, $bytes);

        $this->auditLogService->log(
            AuditAction::TherapistPhotoUpdated,
            $therapist,
            actorId: (int) $therapist->id,
            newValues: ['version' => $version],
        );
    }
}
