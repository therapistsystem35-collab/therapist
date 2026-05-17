<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Hash;

class PatientRepository implements IPatientRepository
{
    public function listForTherapist(int $therapistUserId, ?string $search): Collection
    {
        $query = Patient::query()
            ->with($this->therapistUserEagerLoad($therapistUserId))
            ->whereHas('user', function ($userQuery) use ($therapistUserId): void {
                $userQuery->whereHas('patientTherapists', function ($rel) use ($therapistUserId): void {
                    $rel->whereKey($therapistUserId);
                });
            })
            ->orderByDesc('id');

        if ($search !== null && $search !== '') {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term): void {
                $q->where('first_name', 'like', $term)
                    ->orWhere('middle_name', 'like', $term)
                    ->orWhere('last_name', 'like', $term)
                    ->orWhereHas('user', fn ($userQuery) => $userQuery->where('phone', 'like', $term));
            });
        }

        return $query->get();
    }

    public function findForTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        return Patient::query()
            ->with($this->therapistUserEagerLoad($therapistUserId))
            ->whereKey($patientId)
            ->whereHas('user', function ($userQuery) use ($therapistUserId): void {
                $userQuery->whereHas('patientTherapists', function ($rel) use ($therapistUserId): void {
                    $rel->whereKey($therapistUserId);
                });
            })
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
        $attributes['password'] = Hash::make((string) $attributes['password']);

        return User::create($attributes);
    }

    public function createPatientRecord(array $attributes): Patient
    {
        return Patient::create($attributes);
    }

    public function attachPatientUserToTherapist(int $therapistUserId, int $patientUserId, array $pivotAttributes): void
    {
        $therapist = User::query()->findOrFail($therapistUserId);
        $therapist->therapistPatients()->attach($patientUserId, $pivotAttributes);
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

    /**
     * @return array<string, mixed>
     */
    private function therapistUserEagerLoad(int $therapistUserId): array
    {
        return [
            'user' => function ($userQuery) use ($therapistUserId): void {
                $userQuery->withWhereHas('patientTherapists', function ($tq) use ($therapistUserId): void {
                    $tq->whereKey($therapistUserId);
                });
            },
        ];
    }
}
