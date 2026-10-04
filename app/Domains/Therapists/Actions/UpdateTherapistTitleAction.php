<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Therapists\Enums\TherapistTitle;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use Illuminate\Validation\ValidationException;

/**
 * Sets or clears the optional title shown before the therapist's name (Profile settings).
 */
final class UpdateTherapistTitleAction
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(int $therapistUserId, ?string $title): ?TherapistProfile
    {
        $title = trim((string) $title);
        $normalized = $title === '' ? null : TherapistTitle::tryFrom($title)?->value;

        if ($title !== '' && $normalized === null) {
            throw ValidationException::withMessages(['formProfile.title' => 'Choose a title from the list, or None.']);
        }

        $profile = $this->therapistRepository->findByUserId($therapistUserId);

        if ($profile === null) {
            return null;
        }

        $previous = $profile->title;

        if ($previous === $normalized) {
            return $profile;
        }

        $this->therapistRepository->updateTitle((int) $profile->id, $normalized);
        $updated = $profile->fresh() ?? $profile;

        $this->auditLogService->log(
            'therapist.title_updated',
            $updated,
            actorId: $therapistUserId,
            oldValues: ['title' => $previous],
            newValues: ['title' => $normalized],
        );

        return $updated;
    }
}
