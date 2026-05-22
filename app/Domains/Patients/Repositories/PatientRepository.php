<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;

class PatientRepository implements IPatientRepository
{
    public function listForTherapist(int $therapistUserId, ?string $search): Collection
    {
        $therapistProfileId = $this->resolveTherapistProfileId($therapistUserId);

        if ($therapistProfileId === 0) {
            return new Collection();
        }

        $query = Patient::query()
            ->with('user')
            ->where('therapist_id', $therapistProfileId)
            ->orderByDesc('id');

        if ($search !== null && $search !== '') {
            $term = '%'.$search.'%';
            $query->whereHas('user', function ($userQuery) use ($term): void {
                $userQuery->where('first_name', 'like', $term)
                    ->orWhere('middle_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('email', 'like', $term);
            });
        }

        return $query->get();
    }

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        $therapistProfileId = $this->resolveTherapistProfileId($therapistUserId);

        if ($therapistProfileId === 0) {
            return null;
        }

        return Patient::query()
            ->with('user')
            ->whereKey($patientId)
            ->where('therapist_id', $therapistProfileId)
            ->first();
    }

    public function patientUserEmailExists(string $email): bool
    {
        return User::query()->where('email', $email)->exists();
    }

    public function patientFileNoExists(string $fileNo): bool
    {
        return Patient::query()->where('file_no', $fileNo)->exists();
    }

    public function createPatientUser(array $attributes): User
    {
        $phone = (string) ($attributes['phone'] ?? '');

        $existing = $phone !== ''
            ? User::query()->where('phone', $phone)->first()
            : null;

        if ($existing !== null) {
            return $existing;
        }

        $attributes['password'] = Hash::make((string) $attributes['password']);

        return User::create($attributes);
    }

    public function createPatientRecord(array $attributes): Patient
    {
        return Patient::create($attributes);
    }

    public function findWithUser(int $patientId): Patient
    {
        return Patient::query()
            ->with('user')
            ->whereKey($patientId)
            ->firstOrFail();
    }

    public function updateProfileDetails(Patient $patient, array $attributes): Patient
    {
        $patient->update($attributes);

        return $patient->fresh(['user']);
    }

    private function resolveTherapistProfileId(int $therapistUserId): int
    {
        return (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');
    }
}
