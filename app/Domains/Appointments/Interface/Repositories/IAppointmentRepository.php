<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Domains\Appointments\Enums\AppointmentStatus;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Illuminate\Database\Eloquent\Collection;


interface IAppointmentRepository
{
    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function getForMonth(
        int     $therapistId,
        int     $year,
        int     $month,
        ?string $status    = null,
        ?int    $patientId = null,
    ): Collection;

    /**
     * @return Collection<int, AppointmentSchedule>
     */
    public function getForRange(
        int     $therapistId,
        string  $start,
        string  $end,
        ?string $status    = null,
        ?int    $patientId = null,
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
        ?string $status    = null,
        ?int    $patientId = null,
    ): Collection;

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
}
