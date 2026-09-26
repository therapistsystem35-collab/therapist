<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Therapists\Models\TherapistProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Re-arms a therapist's upcoming reminders after a settings change moved
 * their send instants: reminder timing, or the practice time zone.
 */
final class RearmTherapistUpcomingRemindersAction
{
    public const string ACTION_RESEND_SUPPRESSED_TIMEZONE_CHANGE = 'reminder.resend_suppressed_timezone_change';

    public const string ACTION_TIMEZONE_CHANGE_REARMED = 'reminder.timezone_change_rearmed';

    private const string OUTCOME_REARMED = 'rearmed';

    private const string OUTCOME_IN_FLIGHT_CLAIM = 'in_flight_claim';

    private const string OUTCOME_NOT_DUE_NOW = 'not_due_now';

    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly AppointmentReminderService $reminderService,
        private readonly AppointmentService $appointmentService,
        private readonly AuditLogService $auditLogService,
        private readonly IAppointmentClock $clock,
    ) {}

    public function execute(int $therapistUserId, ?int $actorId = null): void
    {
        $zone = $this->clock->practiceZone($therapistUserId);
        $now = CarbonImmutable::now($zone);

        // One day of slack covers any zone offset; the instant filter below is exact.
        $candidates = $this->reminderRepository->findUnsentScheduledOnOrAfterDate(
            $therapistUserId,
            $now->utc()->subDay()->toDateString(),
        );

        foreach ($candidates as $appointment) {
            if (! $appointment instanceof AppointmentSchedule) {
                continue;
            }

            if ($this->clock->startAt($appointment, $zone)->lte($now)) {
                continue;
            }

            $this->rearmReminder($appointment, 'settings_rearm', $actorId);
        }
    }

    /**
     * The practice zone changed (the profile is already saved). Appointment
     * rows keep their date, time and timezone label; only the instants read
     * from them move, so every future Scheduled row gets:
     *
     *  - its auto-close job re-armed at the new end instant;
     *  - its unsent reminder re-armed from the new zone under a new job id, so
     *    the superseded job exits at its token check. A row an in-flight send
     *    has claimed is left to that send;
     *  - no resend when its reminder already went out: the date and time the
     *    patient was given did not change. That is audited per row.
     *
     * "Future" means not yet over (close) or not yet started (reminder) under
     * either zone's reading. A row that is over only under the new zone is
     * closed straight away; the summary lists those ids so each can be
     * reverted with revertToScheduled. All writes run in one transaction;
     * queue connections dispatch after commit, so a rollback leaves no job
     * behind. Safe to run again with an unchanged zone.
     */
    public function executeForTimezoneChange(
        int $therapistUserId,
        string $previousZone,
        ?int $actorId = null,
    ): void {
        $previousZone = $this->clock->isValidZone($previousZone) ? $previousZone : TherapistTimezone::DEFAULT;
        $zone = $this->clock->practiceZone($therapistUserId);
        $now = CarbonImmutable::now($zone);

        DB::transaction(function () use ($therapistUserId, $previousZone, $zone, $now, $actorId): void {
            $remindersRearmed = 0;
            $closeJobsRearmed = 0;
            $completedOnChange = [];
            $skipped = [
                'reminder_already_sent' => 0,
                self::OUTCOME_IN_FLIGHT_CLAIM => 0,
                self::OUTCOME_NOT_DUE_NOW => 0,
            ];

            // Two days of slack cover the widest gap between any two zones' readings.
            $candidates = $this->reminderRepository->findScheduledOnOrAfterDate(
                $therapistUserId,
                $now->utc()->subDays(2)->toDateString(),
            );

            foreach ($candidates as $appointment) {
                if (! $appointment instanceof AppointmentSchedule) {
                    continue;
                }

                $endsLater = $this->clock->endAt($appointment, $previousZone)->gt($now)
                    || $this->clock->endAt($appointment, $zone)->gt($now);

                if (! $endsLater) {
                    continue;
                }

                $this->appointmentService->rearmAutoClose($appointment);
                $closeJobsRearmed++;

                if ($this->endsOnlyUnderPreviousZone($appointment, $previousZone, $zone, $now)) {
                    $completedOnChange[] = (int) $appointment->id;
                }

                $startsLater = $this->clock->startAt($appointment, $previousZone)->gt($now)
                    || $this->clock->startAt($appointment, $zone)->gt($now);

                if ($appointment->patient_id === null || ! $startsLater) {
                    continue;
                }

                if ($appointment->reminder_sent_at !== null) {
                    $this->auditResendSuppressed($appointment, $previousZone, $zone, $actorId);
                    $skipped['reminder_already_sent']++;

                    continue;
                }

                $outcome = $this->rearmReminder($appointment, 'timezone_change', $actorId);

                if ($outcome === self::OUTCOME_REARMED) {
                    $remindersRearmed++;
                } else {
                    $skipped[$outcome]++;
                }
            }

            $this->auditLogService->log(
                self::ACTION_TIMEZONE_CHANGE_REARMED,
                TherapistProfile::query()->where('user_id', $therapistUserId)->first(),
                $actorId,
                ['timezone' => $previousZone],
                [
                    'timezone' => $zone,
                    'reminders_rearmed' => $remindersRearmed,
                    'close_jobs_rearmed' => $closeJobsRearmed,
                    'completed_on_change_ids' => $completedOnChange,
                    'skipped' => $skipped,
                ],
            );
        });
    }

    /**
     * For the Settings confirm dialog, before the zone is saved: how many
     * Scheduled rows the change would mark completed straight away.
     */
    public function countCompletedByTimezoneChange(int $therapistUserId, string $newZone): int
    {
        $currentZone = $this->clock->practiceZone($therapistUserId);

        if (! $this->clock->isValidZone($newZone) || $newZone === $currentZone) {
            return 0;
        }

        $now = CarbonImmutable::now($newZone);

        return $this->reminderRepository
            ->findScheduledOnOrAfterDate($therapistUserId, $now->utc()->subDays(2)->toDateString())
            ->filter(fn (mixed $appointment): bool => $appointment instanceof AppointmentSchedule
                && $this->endsOnlyUnderPreviousZone($appointment, $currentZone, $newZone, $now))
            ->count();
    }

    /**
     * Not yet over under the previous zone, already over under the new one:
     * the re-armed close job fires at once and marks the row completed.
     */
    private function endsOnlyUnderPreviousZone(
        AppointmentSchedule $appointment,
        string $previousZone,
        string $newZone,
        CarbonImmutable $now,
    ): bool {
        return $this->clock->endAt($appointment, $previousZone)->gt($now)
            && $this->clock->endAt($appointment, $newZone)->lte($now);
    }

    /**
     * Clears the current job id (unless an in-flight send claims the row) and
     * arms from scratch, which mints a new job id when a reminder is due.
     */
    private function rearmReminder(AppointmentSchedule $appointment, string $trigger, ?int $actorId): string
    {
        $appointmentId = (int) $appointment->id;

        if (! $this->reminderRepository->clearJobIdUnlessClaimed($appointmentId)) {
            return self::OUTCOME_IN_FLIGHT_CLAIM;
        }

        $fresh = $this->reminderRepository->findForExecution($appointmentId);

        if ($fresh === null) {
            return self::OUTCOME_NOT_DUE_NOW;
        }

        $this->reminderService->arm($fresh, $trigger, $actorId);

        // arm() stamps the model only when it dispatched a new job.
        return $fresh->reminder_job_id !== null ? self::OUTCOME_REARMED : self::OUTCOME_NOT_DUE_NOW;
    }

    private function auditResendSuppressed(
        AppointmentSchedule $appointment,
        string $previousZone,
        string $zone,
        ?int $actorId,
    ): void {
        $this->auditLogService->log(
            self::ACTION_RESEND_SUPPRESSED_TIMEZONE_CHANGE,
            $appointment,
            $actorId,
            ['timezone' => $previousZone],
            [
                'appointment_id' => (int) $appointment->id,
                'timezone' => $zone,
                'prior_reminder_sent_at' => $appointment->reminder_sent_at?->toIso8601String(),
            ],
        );
    }
}
