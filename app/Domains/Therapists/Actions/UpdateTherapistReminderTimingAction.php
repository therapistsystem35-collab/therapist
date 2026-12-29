<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Events\TherapistReminderTimingChanged;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Repositories\TherapistRepository;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

final class UpdateTherapistReminderTimingAction
{
    public function __construct(
        private readonly TherapistRepository $therapistRepository,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(UpdateTherapistReminderTimingData $data): TherapistProfile
    {
        $profile = $this->therapistRepository->findByUserId($data->therapistUserId);

        if ($profile === null) {
            throw ValidationException::withMessages([
                'therapistUserId' => 'Therapist profile not found.',
            ]);
        }

        $normalizedTime = $this->normalizeReminderTime($data->reminderTime);

        if ($data->reminderMode === ReminderMode::FixedTime && $normalizedTime === null) {
            throw ValidationException::withMessages([
                'reminder_time' => 'A reminder time is required when using a fixed daily time.',
            ]);
        }

        $previousMode = $profile->reminder_mode instanceof ReminderMode
            ? $profile->reminder_mode
            : ReminderMode::Relative;
        $previousTime = $this->normalizeReminderTime(
            is_string($profile->reminder_time) ? $profile->reminder_time : null,
        );

        $updated = $profile;

        if ($previousMode !== $data->reminderMode || $previousTime !== $normalizedTime) {
            $this->therapistRepository->updateReminderTiming(
                (int) $profile->id,
                $data->reminderMode->value,
                $normalizedTime,
            );

            $updated = $profile->fresh() ?? $profile;

            $this->auditLogService->log(
                AuditAction::TherapistReminderTimingUpdated,
                $updated,
                actorId: $data->therapistUserId,
                oldValues: [
                    'reminder_mode' => $previousMode->value,
                    'reminder_time' => $previousTime,
                ],
                newValues: [
                    'reminder_mode' => $data->reminderMode->value,
                    'reminder_time' => $normalizedTime,
                ],
            );
        }

        // Fired on an unchanged save too: the re-arm is idempotent, and
        // re-saving is how a therapist retries one that failed.
        event(new TherapistReminderTimingChanged(
            therapistUserId: $data->therapistUserId,
            actorId: $data->therapistUserId,
        ));

        return $updated;
    }

    private function normalizeReminderTime(?string $reminderTime): ?string
    {
        $trimmed = trim((string) ($reminderTime ?? ''));

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^\d{1,2}:\d{2}$/', $trimmed) === 1) {
            return Carbon::createFromFormat('H:i', $trimmed)?->format('H:i:s');
        }

        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $trimmed) === 1) {
            return Carbon::createFromFormat('H:i:s', $trimmed)?->format('H:i:s');
        }

        return $trimmed;
    }
}
