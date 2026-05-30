<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Patients\Models\Patient;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AdminPatientRepository implements IAdminPatientRepository
{
    public function listWithFilters(AdminPatientFilterData $filters, int $perPage = 20): LengthAwarePaginator
    {
        return $this->baseQuery()
            ->when(
                ! blank($filters->search),
                fn (Builder $q) => $this->applyPatientSearch($q, (string) $filters->search),
            )
            ->when(
                ! blank($filters->therapistSearch),
                fn (Builder $q) => $this->applyTherapistSearch($q, (string) $filters->therapistSearch),
            )
            ->when(
                $this->normalizedStatus($filters->status) === 'active',
                fn (Builder $q) => $q->where('patients.is_active', true),
            )
            ->when(
                $this->normalizedStatus($filters->status) === 'disabled',
                fn (Builder $q) => $q->where('patients.is_active', false),
            )
            ->orderBy('patients.id', 'desc')
            ->paginate($perPage);
    }

    public function countByStatus(): array
    {
        $row = DB::table('patients')
            ->whereNull('deleted_at')
            ->selectRaw(
                'COUNT(*) as total,
                 SUM(CASE WHEN is_active = true THEN 1 ELSE 0 END) as active,
                 SUM(CASE WHEN is_active = false THEN 1 ELSE 0 END) as disabled'
            )
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'active' => (int) ($row->active ?? 0),
            'disabled' => (int) ($row->disabled ?? 0),
        ];
    }

    public function findWithIdentity(int $patientId): ?Patient
    {
        return Patient::withoutGlobalScopes()
            ->with([
                'user',
                'therapist.user',
                'therapist.user.subscriptions' => fn ($q) => $q->orderByDesc('id'),
                'therapist.user.subscriptions.plan',
            ])
            ->find($patientId);
    }

    public function updateActiveStatus(int $patientId, bool $active): void
    {
        Patient::withoutGlobalScopes()
            ->where('id', $patientId)
            ->update(['is_active' => $active]);
    }

    private function baseQuery(): Builder
    {
        return Patient::withoutGlobalScopes()
            ->with(['user', 'therapist.user'])
            ->join('users', 'users.id', '=', 'patients.user_id')
            ->join('therapist_profiles', 'therapist_profiles.id', '=', 'patients.therapist_id')
            ->join('users as therapist_users', 'therapist_users.id', '=', 'therapist_profiles.user_id')
            ->select('patients.*');
    }

    private function applyPatientSearch(Builder $query, string $search): Builder
    {
        $term = '%'.$search.'%';

        return $query->where(function (Builder $inner) use ($term): void {
            $inner
                ->whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$term])
                ->orWhereRaw('LOWER(users.last_name) LIKE LOWER(?)', [$term])
                ->orWhereRaw(
                    "LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE LOWER(?)",
                    [$term],
                )
                ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE LOWER(?)", [$term])
                ->orWhereRaw('LOWER(patients.file_no) LIKE LOWER(?)', [$term]);
        });
    }

    private function applyTherapistSearch(Builder $query, string $search): Builder
    {
        $term = '%'.$search.'%';

        return $query->where(function (Builder $inner) use ($term): void {
            $inner
                ->whereRaw('LOWER(therapist_users.first_name) LIKE LOWER(?)', [$term])
                ->orWhereRaw('LOWER(therapist_users.last_name) LIKE LOWER(?)', [$term])
                ->orWhereRaw(
                    "LOWER(CONCAT(therapist_users.first_name, ' ', therapist_users.last_name)) LIKE LOWER(?)",
                    [$term],
                )
                ->orWhereRaw("LOWER(COALESCE(therapist_users.email, '')) LIKE LOWER(?)", [$term])
                ->orWhere('therapist_users.phone', 'like', $term);
        });
    }

    private function normalizedStatus(?string $status): ?string
    {
        if ($status === null) {
            return null;
        }

        $normalized = strtolower(trim($status));

        return $normalized === '' ? null : $normalized;
    }
}
