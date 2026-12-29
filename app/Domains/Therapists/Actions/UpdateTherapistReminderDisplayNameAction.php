<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Therapists\DTO\UpdateTherapistReminderDisplayNameData;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use App\Domains\Therapists\Support\TherapistTitledName;
use App\Domains\Users\Models\User;
use Illuminate\Validation\ValidationException;

final class UpdateTherapistReminderDisplayNameAction
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(UpdateTherapistReminderDisplayNameData $data): TherapistProfile
    {
        $profile = $this->therapistRepository->findByUserId($data->therapistUserId);

        if ($profile === null) {
            throw ValidationException::withMessages([
                'therapistUserId' => 'Therapist profile not found.',
            ]);
        }

        $profile->loadMissing('user');

        $normalized = $this->normalizeStoredValue($data->reminderDisplayName, $profile->user);
        $previous = $profile->reminder_display_name;

        if ($previous === $normalized) {
            return $profile;
        }

        $this->therapistRepository->updateReminderDisplayName((int) $profile->id, $normalized);

        $updated = $profile->fresh(['user']) ?? $profile;

        $this->auditLogService->log(
            AuditAction::TherapistReminderDisplayNameUpdated,
            $updated,
            actorId: $data->therapistUserId,
            oldValues: ['reminder_display_name' => $previous],
            newValues: ['reminder_display_name' => $normalized],
        );

        return $updated;
    }

    private function normalizeStoredValue(?string $input, ?User $user): ?string
    {
        $trimmed = trim((string) ($input ?? ''));

        if ($trimmed === '') {
            return null;
        }

        $accountName = trim($user?->fullName() ?? '');

        // The default name, with or without "Dr.", is not a custom name.
        if ($accountName !== '' && in_array($trimmed, [$accountName, TherapistTitledName::for($accountName)], true)) {
            return null;
        }

        return $trimmed;
    }
}
