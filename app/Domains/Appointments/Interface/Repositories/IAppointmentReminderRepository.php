<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

interface IAppointmentReminderRepository
{
    public function findForExecution(int $appointmentId): ?AppointmentSchedule;

    public function setJobId(int $appointmentId, string $jobId): void;

    public function clearJobId(int $appointmentId): void;

    public function clearJobIdIfMatches(int $appointmentId, string $jobId): void;

    public function resetState(int $appointmentId): void;

    public function claimForSend(int $appointmentId, string $jobId, string $claimToken): bool;

    public function restoreClaimForRetry(int $appointmentId, string $claimToken, string $jobId): void;

    public function markSentIfCurrent(int $appointmentId, string $jobId): bool;

    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function findUpcomingUnsentScheduledForTherapist(int $therapistUserId): Collection;

    /**
     * Linked, unsent, scheduled appointments whose start falls between now and now plus 24 hours.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function findUnsentScheduledForFixedTimeBatch(
        int $therapistUserId,
        Carbon $now,
    ): Collection;

    public function findPatientRelationship(int $patientId): ?Patient;

    /**
     * @return Collection<int, \App\Domains\Patients\Models\GuardianPatient>
     */
    public function guardianLinksForPatient(int $patientId): Collection;
}
