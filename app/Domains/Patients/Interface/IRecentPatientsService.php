<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface;

use App\Domains\Patients\DTO\Patient\RecentPatientData;

interface IRecentPatientsService
{
    /** Move the patient to the front of the therapist's list (deduped, trimmed). */
    public function record(int $therapistUserId, int $patientId): void;

    /**
     * Openable recent patients, newest first. Ids the therapist can no longer
     * open are dropped and removed from the session.
     *
     * @return list<RecentPatientData>
     */
    public function list(int $therapistUserId): array;
}
