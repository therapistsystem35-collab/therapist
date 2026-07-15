<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Interface\Repositories\IAdminPatientRepository;
use App\Domains\Users\Interface\Services\INameSearchService;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AdminPatientRepository implements IAdminPatientRepository
{
    public function __construct(
        private readonly INameSearchService $nameSearchService,
    ) {}

    public function listWithFilters(
        AdminPatientFilterData $filters,
        int $perPage = 20,
        int $page = 1,
    ): LengthAwarePaginator {
        return $this->filteredUsersQuery($filters)
            ->orderBy('users.id')
            ->paginate(perPage: $perPage, page: $page);
    }

    public function countAllWithFilters(AdminPatientFilterData $filters): int
    {
        return $this->filteredUsersQuery($filters)->count();
    }

    public function listAllWithFilters(AdminPatientFilterData $filters): Collection
    {
        return $this->filteredUsersQuery($filters)
            ->orderBy('users.id', 'desc')
            ->get();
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
                'patients.therapist.therapistProfile',
                'patients.therapist.subscriptions' => fn ($q) => $q->orderByDesc('id'),
                'patients.therapist.subscriptions.plan',
            ])
            ->whereHas(
                'patients',
                fn (Builder $q) => $q->withoutGlobalScopes()->where('patients.id', $patientId),
            )
            ->first();
    }

    public function updateUserIdentity(int $userId, array $data): void
    {
        User::query()
            ->where('id', $userId)
            ->update($data);
    }

    private function filteredUsersQuery(AdminPatientFilterData $filters): Builder
    {
        $query = User::query()
            ->whereHas('patients', fn (Builder $q) => $q->withoutGlobalScopes())
            ->with([
                'patients' => fn ($q) => $q->withoutGlobalScopes()
                    ->with(['therapist.therapistProfile']),
            ]);

        if (! blank($filters->therapistSearch)) {
            $term = '%'.$filters->therapistSearch.'%';

            $query->whereHas('patients', function (Builder $pq) use ($term): void {
                $pq->withoutGlobalScopes()
                    ->whereHas('therapist', function (Builder $tq) use ($term): void {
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

        if (! blank($filters->search)) {
            $term = $filters->search;
            $like = '%'.$term.'%';
            $tier = $this->nameSearchService->resolveMatchingTier(
                $query,
                'users.',
                $term,
                includeMiddleName: false,
            );

            $query->where(function (Builder $q) use ($term, $like, $tier): void {
                if ($tier !== null) {
                    $this->nameSearchService->applyTier(
                        $q,
                        'users.',
                        $term,
                        includeMiddleName: false,
                        tier: $tier,
                    );
                }

                $q->orWhereRaw('LOWER(users.email) LIKE LOWER(?)', [$like])
                    ->orWhere('users.phone', 'LIKE', $like);
            });

            if ($tier !== null && $tier >= 2) {
                $this->nameSearchService->applyScoreOrdering(
                    $query,
                    'users.',
                    $term,
                    includeMiddleName: false,
                );
            }
        }

        return $query;
    }
}
