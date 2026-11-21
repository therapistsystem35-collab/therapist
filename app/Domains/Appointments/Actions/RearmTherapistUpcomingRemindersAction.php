<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentReminderRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Therapists\Models\TherapistProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Re-arms a therapist's upcoming reminders after a settings change moved
 * their send instants (reminder timing, or the practice time zone), or after
 * a plan change gave the therapist reminders.
 */
final class RearmTherapistUpcomingRemindersAction
{
    public const string ACTION_RESEND_SUPPRESSED_TIMEZONE_CHANGE = 'reminder.resend_suppressed_timezone_change';

    public const string ACTION_TIMEZONE_CHANGE_REARMED = 'reminder.timezone_change_rearmed';

    public const string ACTION_PLAN_CHANGE_REARMED = 'reminder.plan_change_rearmed';

    public const string TRIGGER_PLAN_CHANGE = 'plan_change';

    public function __construct(
        private readonly AppointmentReminderRepository $reminderRepository,
        private readonly RearmAppointmentReminderAction $rearmAppointmentReminder,
        private readonly AppointmentService $appointmentService,
        private readonly AuditLogService $auditLogService,
        private readonly IAppointmentClock $clock,
    ) {}

    public function execute(int $therapistUserId, ?int $actorId = null): void
    {
        foreach ($this->upcomingUnsent($therapistUserId) as $appointment) {
            $this->rearmAppointmentReminder->execute($appointment, 'settings_rearm', $actorId);
        }
    }

    /**
     * The therapist's plan now includes reminders (or the plan's automation was turned on).
     * Upcoming unsent appointments with no reminder armed, typically skipped at the feature gate,
     * are armed through the same ladder as a settings re-arm. A row that already has a job or an
     * in-flight claim keeps it, so no appointment ends up with two live jobs; sent rows are never
     * candidates. Fixed-time rows on a later day stay with the daily batch, as arm() decides.
     *
     * @return int Reminders armed.
     */
    public function executeForPlanChange(int $therapistUserId): int
    {
        $armed = 0;

        foreach ($this->upcomingUnsent($therapistUserId) as $appointment) {
            if ($appointment->reminder_job_id !== null) {
                continue;
            }

            $outcome = $this->rearmAppointmentReminder->execute($appointment, self::TRIGGER_PLAN_CHANGE, null);

            if ($outcome === RearmAppointmentReminderAction::OUTCOME_REARMED) {
                $armed++;
            }
        }

        if ($armed > 0) {
            $this->auditLogService->log(
                self::ACTION_PLAN_CHANGE_REARMED,
                TherapistProfile::query()->where('user_id', $therapistUserId)->first(),
                null,
                [],
                ['reminders_rearmed' => $armed, 'trigger' => self::TRIGGER_PLAN_CHANGE],
            );
        }

        return $armed;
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
            $skippedOptedOut = 0;
            $skipped = [
                'reminder_already_sent' => 0,
                RearmAppointmentReminderAction::OUTCOME_IN_FLIGHT_CLAIM => 0,
                RearmAppointmentReminderAction::OUTCOME_NOT_DUE_NOW => 0,
            ];

            // Two days of slack cover the widest gap between any two zones' readings.
            $fromDate = $now->utc()->subDays(2)->toDateString();
            $closeCandidates = $this->reminderRepository->findScheduledOnOrAfterDate(
                $therapistUserId,
                $fromDate,
            );

            foreach ($closeCandidates as $appointment) {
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
            }

            $optedOutCandidates = $this->reminderRepository->findOptedOutUnsentScheduledOnOrAfterDate(
                $therapistUserId,
                $fromDate,
            );

            foreach ($optedOutCandidates as $appointment) {
                if ($appointment instanceof AppointmentSchedule
                    && ($this->clock->startAt($appointment, $previousZone)->gt($now)
                        || $this->clock->startAt($appointment, $zone)->gt($now))) {
                    $skippedOptedOut++;
                }
            }

            $reminderCandidates = $this->reminderRepository->findReminderEligibleScheduledOnOrAfterDate(
                $therapistUserId,
                $fromDate,
            );

            foreach ($reminderCandidates as $appointment) {
                if (! $appointment instanceof AppointmentSchedule) {
                    continue;
                }

                $startsLater = $this->clock->startAt($appointment, $previousZone)->gt($now)
                    || $this->clock->startAt($appointment, $zone)->gt($now);

                if (! $startsLater) {
                    continue;
                }

                if ($appointment->reminder_sent_at !== null) {
                    $this->auditResendSuppressed($appointment, $previousZone, $zone, $actorId);
                    $skipped['reminder_already_sent']++;

                    continue;
                }

                $outcome = $this->rearmAppointmentReminder->execute($appointment, 'timezone_change', $actorId);

                if ($outcome === RearmAppointmentReminderAction::OUTCOME_REARMED) {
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
                    'skipped_opted_out' => $skippedOptedOut,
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
     * Scheduled, unsent, linked rows that have not started yet in the practice zone.
     *
     * @return list<AppointmentSchedule>
     */
    private function upcomingUnsent(int $therapistUserId): array
    {
        $zone = $this->clock->practiceZone($therapistUserId);
        $now = CarbonImmutable::now($zone);

        // One day of slack covers any zone offset; the instant filter below is exact.
        $candidates = $this->reminderRepository->findUnsentScheduledOnOrAfterDate(
            $therapistUserId,
            $now->utc()->subDay()->toDateString(),
        );

        $upcoming = [];

        foreach ($candidates as $appointment) {
            if ($appointment instanceof AppointmentSchedule && $this->clock->startAt($appointment, $zone)->gt($now)) {
                $upcoming[] = $appointment;
            }
        }

        return $upcoming;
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
