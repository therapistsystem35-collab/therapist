<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use Carbon\CarbonImmutable;

/**
 * Backstop for the per-appointment auto close job: completes Scheduled rows whose end
 * (practice zone) has passed, when that end is at or after the configured cutoff.
 * The delayed job stays the primary path; this only catches the rows it missed.
 *
 * Rows are read by `date` first, then each end instant is checked in PHP (zones and
 * durations make a pure SQL bound imprecise). Two days of slack on each side covers any
 * zone offset (UTC-12 … UTC+14) plus the longest duration (480 min).
 */
final class SweepOverdueAppointmentsAction
{
    private const int DATE_SLACK_DAYS = 2;

    public function __construct(
        private readonly AppointmentRepository $repository,
        private readonly CloseAppointmentAtEndTimeAction $close,
        private readonly IAppointmentClock $clock,
    ) {}

    /** Completes the overdue rows and returns how many it closed. */
    public function execute(): int
    {
        $cutoff = self::cutoff();
        $now = CarbonImmutable::now();
        $closed = 0;

        $this->eachScheduled(
            $cutoff->subDays(self::DATE_SLACK_DAYS)->toDateString(),
            $now->addDays(self::DATE_SLACK_DAYS)->toDateString(),
            function (AppointmentSchedule $appointment, CarbonImmutable $end) use ($cutoff, $now, &$closed): void {
                // Cheap pre-check; closeOverdue checks again under the row lock.
                if ($end->lt($now) && $end->gte($cutoff) && $this->close->closeOverdue((int) $appointment->id, $cutoff, $now)) {
                    $closed++;
                }
            },
        );

        return $closed;
    }

    /**
     * Read only: Scheduled rows that already ended, before the cutoff. The sweep leaves
     * them alone. Before the cutoff itself has passed, a row still running is not counted.
     */
    public function countEndedBeforeCutoff(): int
    {
        $bound = CarbonImmutable::now()->min(self::cutoff());
        $count = 0;

        $this->eachScheduled(
            null,
            $bound->addDays(self::DATE_SLACK_DAYS)->toDateString(),
            function (AppointmentSchedule $appointment, CarbonImmutable $end) use ($bound, &$count): void {
                if ($end->lt($bound)) {
                    $count++;
                }
            },
        );

        return $count;
    }

    public static function cutoff(): CarbonImmutable
    {
        return CarbonImmutable::parse(
            (string) config('appointments.auto_close_sweep.cutoff'),
            (string) config('appointments.auto_close_sweep.cutoff_timezone'),
        );
    }

    /**
     * @param  callable(AppointmentSchedule, CarbonImmutable): void  $each  receives the row and its end instant
     */
    private function eachScheduled(?string $from, string $to, callable $each): void
    {
        /** @var array<int, string> $zones */
        $zones = [];

        $this->repository->eachScheduledBetweenDates(
            $from,
            $to,
            (int) config('appointments.auto_close_sweep.batch_size'),
            function (AppointmentSchedule $appointment) use (&$zones, $each): void {
                $therapistId = (int) $appointment->therapist_id;
                $zones[$therapistId] ??= $this->clock->practiceZone($therapistId);

                $each($appointment, $this->clock->endAt($appointment, $zones[$therapistId]));
            },
        );
    }
}
