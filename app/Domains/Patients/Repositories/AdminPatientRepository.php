<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class AdminPatientRepository implements IAdminPatientRepository
{
    public function listWithFilters(AdminPatientFilterData $filters, int $perPage = 20): LengthAwarePaginator
    {
        $query = User::query()
            ->whereHas('patients', fn (Builder $q) => $q->withoutGlobalScopes())
            ->with([
                'patients' => fn ($q) => $q->withoutGlobalScopes()
                    ->with(['therapist.user']),
            ]);

        if (! blank($filters->search)) {
            $term = '%'.$filters->search.'%';

            $query->where(function (Builder $q) use ($term): void {
                $q->whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$term])
                    ->orWhereRaw('LOWER(users.last_name) LIKE LOWER(?)', [$term])
                    ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE LOWER(?)", [$term])
                    ->orWhereRaw('LOWER(users.email) LIKE LOWER(?)', [$term])
                    ->orWhere('users.phone', 'LIKE', $term);
            });
        }

        if (! blank($filters->therapistSearch)) {
            $term = '%'.$filters->therapistSearch.'%';

            $query->whereHas('patients', function (Builder $pq) use ($term): void {
                $pq->withoutGlobalScopes()
                    ->whereHas('therapist.user', function (Builder $tq) use ($term): void {
                        $tq->whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$term])
                            ->orWhereRaw('LOWER(users.last_name) LIKE LOWER(?)', [$term])
                            ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE LOWER(?)", [$term])
                            ->orWhereRaw('LOWER(users.email) LIKE LOWER(?)', [$term])
                            ->orWhere('users.phone', 'LIKE', $term);
                    });
            });
        }

        if ($filters->statusFilter === 'active') {
            $query->whereHas(
                'patients',
                fn (Builder $q) => $q->withoutGlobalScopes()->where('is_active', true),
            );
        } elseif ($filters->statusFilter === 'disabled') {
            $query->whereHas('patients', fn (Builder $q) => $q->withoutGlobalScopes())
                ->whereDoesntHave(
                    'patients',
                    fn (Builder $q) => $q->withoutGlobalScopes()->where('is_active', true),
                );
        }

        return $query
            ->orderBy('users.id', 'desc')
            ->paginate($perPage);
    }

    public function countByStatus(): array
    {
        $total = User::query()
            ->whereHas('patients', fn (Builder $q) => $q->withoutGlobalScopes())
            ->count();

        $active = User::query()
            ->whereHas(
                'patients',
                fn (Builder $q) => $q->withoutGlobalScopes()->where('is_active', true),
            )
            ->count();

        $disabled = User::query()
            ->whereHas('patients', fn (Builder $q) => $q->withoutGlobalScopes())
            ->whereDoesntHave(
                'patients',
                fn (Builder $q) => $q->withoutGlobalScopes()->where('is_active', true),
            )
            ->count();

        return [
            'total' => $total,
            'active' => $active,
            'disabled' => $disabled,
        ];
    }

    public function findWithIdentity(int $patientId): ?User
    {
        return User::query()
            ->with([
                'patients' => fn ($q) => $q->withoutGlobalScopes(),
                'patients.therapist.user',
                'patients.therapist.user.subscriptions' => fn ($q) => $q->orderByDesc('id'),
                'patients.therapist.user.subscriptions.plan',
            ])
            ->whereHas(
                'patients',
                fn (Builder $q) => $q->withoutGlobalScopes()->where('patients.id', $patientId),
            )
            ->first();
    }

    public function updateActiveStatus(int $patientId, bool $active): void
    {
        Patient::withoutGlobalScopes()
            ->where('id', $patientId)
            ->update(['is_active' => $active]);
    }

    public function deletePatient(int $userId): void
    {
        Patient::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->delete();
    }

    public function updateUserIdentity(int $userId, array $data): void
    {
        User::query()
            ->where('id', $userId)
            ->update($data);
    }

    public function updatePatientNationality(int $patientId, ?string $nationality): void
    {
        Patient::withoutGlobalScopes()
            ->where('id', $patientId)
            ->update(['nationality' => $nationality]);
    }
}
