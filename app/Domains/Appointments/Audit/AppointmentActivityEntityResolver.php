<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Audit;

use App\Core\Audit\Presentation\AbstractActivityEntityResolver;
use App\Domains\Appointments\Models\AppointmentSchedule;
use Illuminate\Support\Facades\DB;

final class AppointmentActivityEntityResolver extends AbstractActivityEntityResolver
{
    public function canonicalType(): string
    {
        return 'appointment';
    }

    public function entityTypes(): array
    {
        return ['appointment_schedule', AppointmentSchedule::class];
    }

    public function resolve(array $ids): array
    {
        return DB::table('appointment_schedules as a')
            ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'p.user_id')
            ->leftJoin('users as tu', 'tu.id', '=', 'a.therapist_id')
            ->leftJoin('injuries as i', 'i.id', '=', 'a.injury_id')
            ->whereIn('a.id', $ids)
            ->get(['a.id', 'a.date', 'a.time', 'a.location_type', 'a.guest_patient_name', 'pu.first_name', 'pu.middle_name', 'pu.last_name', 'pu.email', 'p.deleted_at as patient_deleted_at', 'tu.first_name as therapist_first_name', 'tu.middle_name as therapist_middle_name', 'tu.last_name as therapist_last_name', 'i.title'])
            ->map(function (object $row): array {
                $patient = $this->personName($row);
                if ($patient === 'Unknown person' && trim((string) $row->guest_patient_name) !== '') {
                    $patient = trim((string) $row->guest_patient_name);
                }

                return [
                    'id' => (int) $row->id, 'kind' => 'appointment', 'name' => $patient,
                    'therapist' => trim(implode(' ', array_filter([(string) $row->therapist_first_name, (string) $row->therapist_middle_name, (string) $row->therapist_last_name]))),
                    'title' => trim((string) $row->title), 'date' => $row->date !== null ? (string) $row->date : null,
                    'time' => $row->time !== null ? (string) $row->time : null,
                    'location' => $row->location_type !== null ? (string) $row->location_type : null,
                    'deleted' => $row->patient_deleted_at !== null,
                ];
            })->mapWithKeys(static fn (array $row): array => [$row['id'] => $row])->all();
    }
}
