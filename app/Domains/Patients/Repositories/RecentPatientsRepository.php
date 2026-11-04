<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\IRecentPatientsRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Support\Collection;

final class RecentPatientsRepository implements IRecentPatientsRepository
{
    public function findOpenableByIds(array $patientIds, int $therapistUserId): Collection
    {
        if ($patientIds === [] || $therapistUserId <= 0) {
            return collect();
        }

        // Same rule as opening a patient page (therapist_id + SoftDeletes scope),
        // plus a live users row. Narrow columns: nothing encrypted is selected.
        return Patient::query()
            ->join('users', 'users.id', '=', 'patients.user_id')
            ->whereNull('users.deleted_at')
            ->whereIn('patients.id', $patientIds)
            ->where('patients.therapist_id', $therapistUserId)
            ->get([
                'patients.id',
                'patients.user_id',
                'patients.file_no',
                'users.first_name as user_first_name',
                'users.middle_name as user_middle_name',
                'users.last_name as user_last_name',
            ])
            ->map(static function (Patient $patient): Patient {
                $user = (new User)->forceFill([
                    'id' => $patient->user_id,
                    'first_name' => $patient->getAttribute('user_first_name'),
                    'middle_name' => $patient->getAttribute('user_middle_name'),
                    'last_name' => $patient->getAttribute('user_last_name'),
                ]);

                return $patient->setRelation('user', $user);
            })
            ->keyBy(static fn (Patient $patient): int => (int) $patient->id);
    }
}
