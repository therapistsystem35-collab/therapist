<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Interface\Services\IAppointmentClock;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentReminderService;
use Carbon\CarbonInterface;
use Closure;

/**
 * Auto-closes a scheduled appointment when its end window elapses.
 *
 * Distinct from interactive complete via AppointmentService::complete():
 * correlates via close_job_id (supersession-safe) and does not require an
 * interactive therapist actor.
 *
 * Two entry points share one close: execute() for the per-appointment delayed
 * job, closeOverdue() for the backstop sweep that catches rows whose job was
 * lost. The decision runs under the row lock (AppointmentRepository::completeIfScheduled),
 * so the two can never both complete one row.
 */
final class CloseAppointmentAtEndTimeAction
{
    public function __construct(
        private readonly AppointmentReminderService $reminderService,
        private readonly AppointmentRepository $repository,
        private readonly IAppointmentClock $clock,
    ) {}

    public function execute(int $appointmentId, string $jobId): void
    {
        $this->close(
            $appointmentId,
            static fn (AppointmentSchedule $appointment): bool => $appointment->close_job_id === $jobId,
        );
    }

    /**
     * Sweep path: closes the row only while its end instant (practice zone) lies in
     * [$cutoff, $now). Rows that ended before the cutoff are never touched.
     */
    public function closeOverdue(int $appointmentId, CarbonInterface $cutoff, CarbonInterface $now): bool
    {
        return $this->close($appointmentId, function (AppointmentSchedule $appointment) use ($cutoff, $now): bool {
            $end = $this->clock->endAt($appointment);

            return $end->lt($now) && $end->gte($cutoff);
        });
    }

    /**
     * @param  Closure(AppointmentSchedule): bool  $stillDue
     */
    private function close(int $appointmentId, Closure $stillDue): bool
    {
        if (! $this->repository->completeIfScheduled($appointmentId, $stillDue)) {
            return false;
        }

        $this->reminderService->invalidate($appointmentId);

        return true;
    }
}
