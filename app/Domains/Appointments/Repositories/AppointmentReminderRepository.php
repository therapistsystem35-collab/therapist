<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use Illuminate\Database\Eloquent\Collection;

final class AppointmentReminderRepository implements IAppointmentReminderRepository
{
    public function findForExecution(int $appointmentId): ?AppointmentSchedule
    {
        return AppointmentSchedule::query()
            ->with(['therapist.therapistProfile', 'patient.user', 'therapistLocation'])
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
