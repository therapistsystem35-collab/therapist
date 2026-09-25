<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Actions;

use App\Domains\Appointments\Actions\RearmTherapistUpcomingRemindersAction;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\DTO\UpdateTherapistReminderTimingData;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Therapists\Interface\Repositories\ITherapistRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

final class UpdateTherapistReminderTimingAction
{
    public function __construct(
        private readonly ITherapistRepository $therapistRepository,
        private readonly IAuditLogService $auditLogService,
        private readonly RearmTherapistUpcomingRemindersAction $rearmUpcomingReminders,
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
                'formReminderTime' => 'A reminder time is required when using a fixed daily time.',
            ]);
        }

        $previousMode = $profile->reminder_mode instanceof ReminderMode
            ? $profile->reminder_mode
            : ReminderMode::Relative;
        $previousTime = $this->normalizeReminderTime(
            is_string($profile->reminder_time) ? $profile->reminder_time : null,
        );

        if ($previousMode === $data->reminderMode && $previousTime === $normalizedTime) {
            return $profile;
        }

        $this->therapistRepository->updateReminderTiming(
            (int) $profile->id,
            $data->reminderMode->value,
            $normalizedTime,
        );

        $updated = $profile->fresh() ?? $profile;

        $this->auditLogService->log(
            'therapist.reminder_timing_updated',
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

        $this->rearmUpcomingReminders->execute($data->therapistUserId, $data->therapistUserId);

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
