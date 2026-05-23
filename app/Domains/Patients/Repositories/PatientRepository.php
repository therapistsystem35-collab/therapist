<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PatientRepository implements IPatientRepository
{
    public function listForTherapist(int $therapistUserId, ?string $search = null, ?string $dob = null, ?string $status = null): Collection
    {
        $therapistProfileId = $this->resolveTherapistProfileId($therapistUserId);

        if ($therapistProfileId === 0) {
            return new Collection();
        }

        // Join users for identity-field filtering and ordering. Identity fields
        // (first/middle/last/email/date_of_birth/phone) live on users after the
        // identity refactor. Phone is plain text — LIKE works directly.
        $query = Patient::query()
            ->select(
                'patients.id',
                'patients.file_no',
                'patients.therapist_id',
                'patients.user_id',
                'patients.blood_type',
                'patients.is_active',
                'users.first_name',
                'users.middle_name',
                'users.last_name',
                'users.phone',
                'users.email',
                'users.date_of_birth',
                'users.gender',
            )
            ->join('users', 'users.id', '=', 'patients.user_id')
            ->where('patients.therapist_id', $therapistProfileId)
            ->when(! blank($search), function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(function ($inner) use ($term): void {
                    $inner->whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$term])
                        ->orWhereRaw('LOWER(users.last_name) LIKE LOWER(?)', [$term])
                        ->orWhereRaw('LOWER(users.middle_name) LIKE LOWER(?)', [$term])
                        ->orWhereRaw(
                            "LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE LOWER(?)",
                            [$term],
                        )
                        ->orWhereRaw(
                            "LOWER(CONCAT(users.first_name, ' ', COALESCE(users.middle_name, ''), ' ', users.last_name)) LIKE LOWER(?)",
                            [$term],
                        )
                        ->orWhere('users.phone', 'like', $term)
                        ->orWhereRaw('LOWER(users.email) LIKE LOWER(?)', [$term]);
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('patients.is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('patients.is_active', false))
            ->orderBy('users.last_name')
            ->orderBy('users.first_name')
            ->with('user');

        return $query->get();
    }

    public function findByOwningTherapistProfile(int $patientId, int $therapistProfileId): ?Patient
    {
        return Patient::query()
            ->whereKey($patientId)
            ->where('therapist_id', $therapistProfileId)
            ->first();
    }

    public function countActiveForTherapist(int $therapistProfileId): int
    {
        return Patient::query()
            ->where('therapist_id', $therapistProfileId)
            ->where('is_active', true)
            ->count();
    }

    public function searchDropdown(int $therapistId, ?string $term = null, int $limit = 5): SupportCollection
    {
        // Dropdown widget feed: searches ALL users with role='patient' across
        // the whole system (NOT scoped to this therapist's patients). The
        // therapist scope is applied only to the file_no / patient_id /
        // is_my_patient correlated subqueries so we can flag and route each
        // result properly. Soft-deleted patients are excluded everywhere.
        $query = DB::table('users')
            ->where('users.role', UserRole::Patient->value)
            ->select(
                'users.id',
                'users.first_name',
                'users.middle_name',
                'users.last_name',
                'users.phone',
                'users.email',
                'users.date_of_birth',
                'users.gender',
                DB::raw('('
                    .'SELECT p.file_no FROM patients p '
                    ."WHERE p.user_id = users.id AND p.therapist_id = {$therapistId} AND p.deleted_at IS NULL "
                    .'LIMIT 1'
                    .') as file_no'),
                DB::raw('('
                    .'SELECT p.id FROM patients p '
                    ."WHERE p.user_id = users.id AND p.therapist_id = {$therapistId} AND p.deleted_at IS NULL "
                    .'LIMIT 1'
                    .') as patient_id'),
                DB::raw('EXISTS('
                    .'SELECT 1 FROM patients p '
                    ."WHERE p.user_id = users.id AND p.therapist_id = {$therapistId} AND p.deleted_at IS NULL"
                    .') as is_my_patient'),
            );

        if (blank($term)) {
            $query->orderByDesc('users.created_at');
        } else {
            $like = '%'.$term.'%';
            $query->where(function ($q) use ($like): void {
                $q->whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$like])
                    ->orWhereRaw('LOWER(users.last_name) LIKE LOWER(?)', [$like])
                    ->orWhereRaw('LOWER(users.middle_name) LIKE LOWER(?)', [$like])
                    ->orWhereRaw(
                        "LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE LOWER(?)",
                        [$like],
                    )
                    ->orWhereRaw(
                        "LOWER(CONCAT(users.first_name, ' ', COALESCE(users.middle_name, ''), ' ', users.last_name)) LIKE LOWER(?)",
                        [$like],
                    )
                    ->orWhere('users.phone', 'like', $like)
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE LOWER(?)", [$like]);
            })->orderByRaw('LOWER(users.last_name), LOWER(users.first_name)');
        }

        return $query->limit($limit)->get();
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
