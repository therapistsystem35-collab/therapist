<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Jobs;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Closes a single appointment exactly when its end time elapses.
 *
 * One job is dispatched per appointment at creation / reschedule, with the
 * queue's delay set to the appointment's end-of-window. This replaces the
 * old polling job — no table scan, no schedule, scales with the number of
 * scheduled appointments rather than the size of the table.
 *
 * Supersession is handled via the `$jobId` correlation token: each dispatch
 * mints a UUID, stored both on the job payload and on the appointment row
 * (close_job_id). A reschedule / cancel / missed rewrites or nulls that
 * column, so when an obsolete job eventually runs it sees the mismatch and
 * exits silently. No queue-driver-specific deletion API is required.
 */
class CloseAppointmentAtEndTimeJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Failure is acceptable — the appointment simply stays Scheduled and the
     * therapist can complete it manually. No retries.
     */
    public int $tries = 1;

    /**
     * Single SELECT plus a single UPDATE. 30 seconds is generous.
     */
    public int $timeout = 30;

    public function __construct(
        public readonly int $appointmentId,
        public readonly string $jobId,
    ) {}

    public function handle(): void
    {
        $appointment = AppointmentSchedule::query()->find($this->appointmentId);

        if ($appointment === null) {
            return;
        }

        if ($appointment->status !== AppointmentStatus::Scheduled) {
            return;
        }

        if ($appointment->close_job_id !== $this->jobId) {
            return;
        }

        $appointment->forceFill([
            'status'       => AppointmentStatus::Completed->value,
            'close_job_id' => null,
        ])->save();

        Log::info('CloseAppointmentAtEndTimeJob completed appointment', [
            'appointment_id' => $appointment->id,
            'therapist_id'   => $appointment->therapist_id,
        ]);
    }
}
