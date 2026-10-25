<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Support\AppointmentReminderClaimToken;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class AppointmentReminderRepository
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

    /**
     * Clear the job id unless an in-flight send() holds a claim on the row.
     * False when the row is claimed (or gone): leave it to that send.
     */
    public function clearJobIdUnlessClaimed(int $appointmentId): bool
    {
        return AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->where(static fn (Builder $query) => $query
                ->whereNull('reminder_job_id')
                ->orWhere('reminder_job_id', 'not like', AppointmentReminderClaimToken::PREFIX.'%'))
            ->update(['reminder_job_id' => null]) === 1;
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

    /**
     * Scheduled, unsent, linked appointments on or after a naive calendar date.
     *
     * `date` / `time` are wall clocks read in the practice zone, so this is a
     * coarse candidate set. Callers filter by instant via IAppointmentClock.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function findUnsentScheduledOnOrAfterDate(int $therapistUserId, string $fromDate): Collection
    {
        return $this->unsentScheduledQuery($therapistUserId)
            ->where('date', '>=', $fromDate)
            ->orderBy('date')
            ->orderBy('time')
            ->orderBy('id')
            ->get();
    }

    /**
     * One patient's Scheduled, unsent appointments on or after a naive
     * calendar date. Coarse candidate set; callers filter by instant via
     * IAppointmentClock.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function findUnsentScheduledForPatientOnOrAfterDate(int $patientId, string $fromDate): Collection
    {
        return AppointmentSchedule::query()
            ->where('patient_id', $patientId)
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNull('reminder_sent_at')
            ->where('date', '>=', $fromDate)
            ->orderBy('date')
            ->orderBy('time')
            ->orderBy('id')
            ->get();
    }

    /**
     * Scheduled, unsent, linked appointments inside an inclusive naive date
     * range. Coarse candidate set for the fixed-time batch window; callers
     * filter by instant via IAppointmentClock.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function findUnsentScheduledBetweenDates(
        int $therapistUserId,
        string $fromDate,
        string $toDate,
    ): Collection {
        return $this->unsentScheduledQuery($therapistUserId)
            ->whereBetween('date', [$fromDate, $toDate])
            ->orderBy('date')
            ->orderBy('time')
            ->orderBy('id')
            ->get();
    }

    /**
     * Same coarse window as findUnsentScheduledBetweenDates, for many therapists at once.
     *
     * @param  list<int>  $therapistUserIds
     * @return Collection<int, Collection<int, AppointmentSchedule>> keyed by therapist_id
     */
    public function findUnsentScheduledBetweenDatesForTherapists(
        array $therapistUserIds,
        string $fromDate,
        string $toDate,
    ): Collection {
        $therapistUserIds = array_values(array_unique(array_filter(
            $therapistUserIds,
            static fn (mixed $id): bool => (int) $id > 0,
        )));

        if ($therapistUserIds === []) {
            return new Collection;
        }

        return AppointmentSchedule::query()
            ->whereIn('therapist_id', $therapistUserIds)
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNull('reminder_sent_at')
            ->whereNotNull('patient_id')
            ->whereHas('patient', static fn (Builder $query) => $query
                ->where(static fn (Builder $preference) => $preference
                    ->whereNull('appointment_reminders_enabled')
                    ->orWhere('appointment_reminders_enabled', true)))
            ->whereBetween('date', [$fromDate, $toDate])
            ->orderBy('date')
            ->orderBy('time')
            ->orderBy('id')
            ->get()
            ->groupBy(static fn (AppointmentSchedule $appointment): int => (int) $appointment->therapist_id);
    }

    /**
     * Every Scheduled row (sent or not, linked or guest) on or after a naive
     * calendar date. Coarse candidate set for a practice zone change; callers
     * filter by instant via IAppointmentClock.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function findScheduledOnOrAfterDate(int $therapistUserId, string $fromDate): Collection
    {
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', AppointmentStatus::Scheduled)
            ->where('date', '>=', $fromDate)
            ->orderBy('date')
            ->orderBy('time')
            ->orderBy('id')
            ->get();
    }

    /**
     * Scheduled, linked rows whose patient accepts reminders. Sent rows are
     * included because timezone changes audit reminders that are not resent.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function findReminderEligibleScheduledOnOrAfterDate(int $therapistUserId, string $fromDate): Collection
    {
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNotNull('patient_id')
            ->whereHas('patient', static fn (Builder $query) => $query
                ->where(static fn (Builder $preference) => $preference
                    ->whereNull('appointment_reminders_enabled')
                    ->orWhere('appointment_reminders_enabled', true)))
            ->where('date', '>=', $fromDate)
            ->orderBy('date')
            ->orderBy('time')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, AppointmentSchedule> */
    public function findOptedOutUnsentScheduledOnOrAfterDate(int $therapistUserId, string $fromDate): Collection
    {
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNull('reminder_sent_at')
            ->whereNotNull('patient_id')
            ->whereHas('patient', static fn (Builder $query) => $query
                ->where('appointment_reminders_enabled', false))
            ->where('date', '>=', $fromDate)
            ->orderBy('date')
            ->orderBy('time')
            ->orderBy('id')
            ->get();
    }

    public function markSentIfCurrent(int $appointmentId, string $jobId, CarbonInterface $sentAt): bool
    {
        return AppointmentSchedule::query()
            ->whereKey($appointmentId)
            ->where('status', AppointmentStatus::Scheduled->value)
            ->where('reminder_job_id', $jobId)
            ->whereNull('reminder_sent_at')
            ->update([
                'reminder_job_id' => null,
                'reminder_sent_at' => $sentAt,
            ]) === 1;
    }

    /**
     * @return Builder<AppointmentSchedule>
     */
    private function unsentScheduledQuery(int $therapistUserId): Builder
    {
        return AppointmentSchedule::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', AppointmentStatus::Scheduled)
            ->whereNull('reminder_sent_at')
            ->whereNotNull('patient_id')
            ->whereHas('patient', static fn (Builder $query) => $query
                ->where(static fn (Builder $preference) => $preference
                    ->whereNull('appointment_reminders_enabled')
                    ->orWhere('appointment_reminders_enabled', true)));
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
