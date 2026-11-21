<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface;

use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Collection;

interface IRecentPatientsRepository
{
    /**
     * Patients among `$patientIds` this therapist can open today: own rows,
     * neither the patients row nor the user soft-deleted. One query; each
     * Patient carries a name-only `user` relation.
     *
     * @param  list<int>  $patientIds
     * @return Collection<int, Patient> keyed by patient id
     */
    public function findOpenableByIds(array $patientIds, int $therapistUserId): Collection;
}
