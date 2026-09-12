<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\DTO\UpdateTherapistReminderDisplayNameData;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;
use Illuminate\Validation\ValidationException;

final class UpdateTherapistReminderDisplayNameAction
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IAuditLogService $auditLogService,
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
            'therapist.reminder_display_name_updated',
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

        $accountName = trim(UserNamePresenter::format($user));

        if ($accountName !== '' && $trimmed === $accountName) {
            return null;
        }

        return $trimmed;
    }
}
