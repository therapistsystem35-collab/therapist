<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

final class AppointmentReminderRepository implements IAppointmentReminderRepository
{
    public function findForExecution(int $appointmentId): ?AppointmentSchedule
    {
        return AppointmentSchedule::query()
            ->with([
                'therapist.therapistProfile',
                'patient.user',
                'therapistLocation' => static fn ($query) => $query->withTrashed(),
            ])
            ->find($appointmentId);
    }

    public function setJobId(int $appointmentId, string $jobId): void
    {
        AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->update(['reminder_job_id' => $jobId]);
    }

    public function clearJobId(int $appointmentId): void
    {
        AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->update(['reminder_job_id' => null]);
    }

    public function clearJobIdIfMatches(int $appointmentId, string $jobId): void
    {
        AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->where('reminder_job_id', $jobId)
            ->update(['reminder_job_id' => null]);
    }

    public function resetState(int $appointmentId): void
    {
        AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->update([
                'reminder_job_id' => null,
                'reminder_sent_at' => null,
            ]);
    }

    public function claimForSend(int $appointmentId, string $jobId, string $claimToken): bool
    {
        return AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->whereNotNull('patient_id')
            ->where('reminder_job_id', $jobId)
            ->whereNull('reminder_sent_at')
            ->update(['reminder_job_id' => $claimToken]) === 1;
    }

    public function restoreClaimForRetry(int $appointmentId, string $claimToken, string $jobId): void
    {
        AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->whereNotNull('patient_id')
            ->where('reminder_job_id', $claimToken)
            ->whereNull('reminder_sent_at')
            ->update(['reminder_job_id' => $jobId]);
    }

    public function findUpcomingUnsentScheduledForTherapist(int $therapistUserId): Collection
    {
        $now = now(config('app.timezone'));
        $today = $now->toDateString();
        $clock = $now->format('H:i:s');

        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNull('reminder_sent_at')
            ->whereNotNull('patient_id')
            ->where(function ($query) use ($today, $clock): void {
                $query->where('date', '>', $today)
                    ->orWhere(function ($sameDay) use ($today, $clock): void {
                        $sameDay->where('date', '=', $today)
                            ->where('time', '>', $clock);
                    });
            })
            ->get();
    }

    public function findUnsentScheduledForFixedTimeBatch(
        int $therapistUserId,
        Carbon $now,
    ): Collection {
        $tz = (string) config('app.timezone');
        $localNow = $now->copy()->timezone($tz);
        $windowEnd = $localNow->copy()->addHours(24);

        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistUserId)
            ->whereRaw('(date + "time") > ? AND (date + "time") <= ?', [
                $localNow->format('Y-m-d H:i:s'),
                $windowEnd->format('Y-m-d H:i:s'),
            ])
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNull('reminder_sent_at')
            ->whereNotNull('patient_id')
            ->orderBy('time')
            ->orderBy('id')
            ->get();
    }

    public function markSentIfCurrent(int $appointmentId, string $jobId): bool
    {
        return AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->where('reminder_job_id', $jobId)
            ->whereNull('reminder_sent_at')
            ->update([
                'reminder_job_id' => null,
                'reminder_sent_at' => now(),
            ]) === 1;
    }

    public function findPatientRelationship(int $patientId): ?Patient
    {
        return Patient::query()
            ->with('user')
            ->find($patientId);
    }

    public function guardianLinksForPatient(int $patientId): Collection
    {
        return GuardianPatient::query()
            ->active()
            ->with('guardianUser')
            ->where('patient_id', $patientId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }
}
