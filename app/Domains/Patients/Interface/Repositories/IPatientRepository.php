<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

interface IPatientRepository
{

    public function listForTherapist(int $therapistUserId, ?string $search = null, ?string $dob = null, ?string $status = null): Collection;

    public function searchDropdown(int $therapistId, ?string $term = null, int $limit = 5): SupportCollection;

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient;

    /**
     * Resolve a patient by id scoped directly to a `therapist_profiles.id`
     * (not the therapist user_id). Used by deactivate/reactivate flows
     * where the caller already knows the owning profile id.
     */
    public function findByOwningTherapistProfile(int $patientId, int $therapistProfileId): ?Patient;

    /**
     * Fast indexed count of `is_active = true` patients owned by the
     * given therapist profile. Powers the dashboard "Active patients"
     * card and the inactivity background job.
     */
    public function countActiveForTherapist(int $therapistProfileId): int;

    public function patientUserEmailExists(string $email): bool;

    public function patientFileNoExists(string $fileNo): bool;

    public function createPatientUser(array $attributes): User;

    public function createPatientRecord(array $attributes): Patient;

    public function findWithUser(int $patientId): Patient;

    public function updateProfileDetails(Patient $patient, array $attributes): Patient;
}
