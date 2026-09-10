<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderService;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Therapists\Enums\ReminderMode;
use App\Domains\Users\Models\User;

final class RearmTherapistUpcomingRemindersAction
{
    public function __construct(
        private readonly IAppointmentReminderRepository $reminderRepository,
        private readonly IAppointmentReminderService $reminderService,
    ) {}

    public function execute(int $therapistUserId, ?int $actorId = null): void
    {
        $mode = $this->reminderModeForTherapist($therapistUserId);
        $appointments = $this->reminderRepository
            ->findUpcomingUnsentScheduledForTherapist($therapistUserId);
        $today = now(config('app.timezone'))->toDateString();

        foreach ($appointments as $appointment) {
            if (! $appointment instanceof AppointmentSchedule) {
                continue;
            }

            $appointmentId = (int) $appointment->id;
            $this->reminderService->invalidate($appointmentId);

            // Fixed-time: clear stale delayed tokens only. The daily batch owns
            // future calendar days. Same-day rows may get an immediate fallback
            // via arm() when today's reminder_time has already passed.
            if ($mode === ReminderMode::FixedTime
                && $appointment->date->format('Y-m-d') > $today) {
                continue;
            }

            $fresh = $this->reminderRepository->findForExecution($appointmentId);

            if ($fresh === null) {
                continue;
            }

            $this->reminderService->arm($fresh, 'settings_rearm', $actorId);
        }
    }

    private function reminderModeForTherapist(int $therapistUserId): ReminderMode
    {
        $therapist = User::query()
            ->with('therapistProfile')
            ->find($therapistUserId);

        $mode = $therapist?->therapistProfile?->reminder_mode;

        return $mode instanceof ReminderMode ? $mode : ReminderMode::Relative;
    }
}
