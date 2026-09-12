<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Illuminate\Database\Eloquent\Collection;


interface IAppointmentRepository
{
    /**
     * `$therapistId` is the therapist's `users.id` (matches `appointment_schedules.therapist_id`).
     */
    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function getForMonth(
        int     $therapistId,
        int     $year,
        int     $month,
        ?string $status       = null,
        ?int    $patientId    = null,
        ?string $locationType = null,
        ?string $guestName    = null,
    ): Collection;

    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function getForRange(
        int     $therapistId,
        string  $start,
        string  $end,
        ?string $status       = null,
        ?int    $patientId    = null,
        ?string $locationType = null,
        ?string $guestName    = null,
    ): Collection;

    /**
     * Full appointments for a single date, eager-loaded with patient +
     * injury for the day grid and the "today" stat block.
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function getForDate(
        int     $therapistId,
        string  $date,
        ?string $status       = null,
        ?int    $patientId    = null,
        ?string $locationType = null,
        ?string $guestName    = null,
    ): Collection;

    /**
     * All appointments for one patient under a therapist, newest first
     * (chronological descending by date/time).
     *
     * @return Collection<int, AppointmentSchedule>
     */
    public function listForPatient(int $therapistId, int $patientId): Collection;

    /**
     * Distinct walk-in (guest) names booked by the therapist, matching $term.
     *
     * @return list<string>
     */
    public function searchGuestNames(int $therapistId, string $term, int $limit = 5): array;

    public function findForTherapist(int $id, int $therapistId): ?AppointmentSchedule;

    public function create(array $data): AppointmentSchedule;

    public function update(int $id, array $data): AppointmentSchedule;
    public function updateStatus(int $id, AppointmentStatus $status): void;
    public function updateCloseJobId(int $id, ?string $jobId): void;

    public function delete(int $id): void;
    public function countForWeek(int $therapistId, string $start, string $end): int;
    public function countByStatusForWeek(
        int $therapistId,
        AppointmentStatus $status,
        string $start,
        string $end
    ): int;
    public function countUniquePatientsForWeek(
        int $therapistId,
        string $start,
        string $end
    ): int;

    /**
     * Stat-card count: every non-cancelled appointment that lands on
     * $date for $therapistId. Cancelled rows stay in the table for
     * audit purposes but never count against the "today's plan" tile —
     * they're noise to the therapist's working day.
     */
    public function countForDate(int $therapistId, string $date): int;

    /**
     * Stat-card count: appointments inside the inclusive [$start, $end]
     * date range, optionally restricted to a single status. Powers the
     * "remaining this week" tile (today → Saturday filtered to
     * 'scheduled') without forcing every caller to roll its own query.
     */
    public function countForRange(
        int     $therapistId,
        string  $start,
        string  $end,
        ?string $status = null,
    ): int;

    /**
     * Visit ordinal for one appointment: count of non-cancelled rows for the
     * same (therapist, patient) with id <= $appointmentId. Guest/null patient → 0.
     */
    public function visitNumberFor(
        int $therapistId,
        int $appointmentId,
        ?int $patientId,
    ): int;

    /**
     * Batch visit ordinals for calendar/day sets. Keys are appointment ids.
     *
     * @param  list<array{id: int, patient_id: int|null}>  $appointments
     * @return array<int, int>
     */
    public function visitNumbersFor(int $therapistId, array $appointments): array;

    /**
     * Non-cancelled, non-missed appointments in the current Sun–Sat week
     * (30s cached under `therapist:{id}:appt_this_week_count`). Bust via
     * Appointments page invalidateCache on writes.
     */
    public function countThisWeekCached(int $therapistUserId): int;
}
