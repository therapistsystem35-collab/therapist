<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Core\Support\NameSearchService;
use App\Domains\Patients\DTO\Patient\AdminPatientFilterData;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientUniqueConstraint;
use App\Domains\Users\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AdminPatientRepository
{
    public function __construct(
        private readonly NameSearchService $nameSearchService,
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

    public function listAllWithFilters(AdminPatientFilterData $filters, ?int $limit = null): Collection
    {
        $query = $this->filteredUsersQuery($filters)
            ->orderBy('users.id', 'desc');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    public function countByStatus(): array
    {
        $base = User::query()
            ->whereHas('patients', fn (Builder $q) => $q->withoutGlobalScopes());

        $total = (clone $base)->count();
        $active = (clone $base)->where('users.is_active', true)->count();
        $disabled = (clone $base)->where('users.is_active', false)->count();
        $open = $this->constrainHasOpenCase(clone $base)->count();
        $closed = $this->constrainHasNoOpenCase(clone $base)->count();

        return [
            'total' => $total,
            'active' => $active,
            'disabled' => $disabled,
            'open' => $open,
            'closed' => $closed,
        ];
    }

    /**
     * The patient record behind an admin URL; `withTrashed` also finds a soft-deleted one (permanent delete).
     */
    public function findRecord(int $patientId, bool $withTrashed = false): ?Patient
    {
        $query = $withTrashed ? Patient::withTrashed() : Patient::query();

        return $query->find($patientId);
    }

    public function latestRecordIdForUser(int $userId): ?int
    {
        $id = Patient::query()->where('user_id', $userId)->latest('id')->value('id');

        return $id !== null ? (int) $id : null;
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
        try {
            // Nested transaction → savepoint so a 23505 does not abort an outer
            // RefreshDatabase / service transaction before we translate the error.
            DB::transaction(function () use ($userId, $data): void {
                User::query()
                    ->findOrFail($userId)
                    ->forceFill($data)
                    ->save();
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_PHONE)) {
                throw new RuntimeException(PatientUniqueConstraint::phoneInUseByAnotherAccountMessage());
            }

            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_EMAIL)) {
                throw new RuntimeException(PatientUniqueConstraint::emailInUseByAnotherAccountMessage());
            }

            throw $exception;
        }
    }

    public function listGuardianLinks(int $patientId): Collection
    {
        return GuardianPatient::query()
            ->where('patient_id', $patientId)
            ->with('guardianUser')
            ->get();
    }

    /**
     * @return array{guardian: User, phone_changed: bool}
     */
    public function updateGuardianContact(int $patientId, array $data): array
    {
        try {
            return DB::transaction(function () use ($patientId, $data): array {
                $link = GuardianPatient::query()
                    ->whereKey($data['guardian_patient_id'])
                    ->where('patient_id', $patientId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $guardian = User::query()->lockForUpdate()->findOrFail($link->guardian_user_id);
                $phoneChanged = (string) $guardian->phone !== (string) $data['phone'];

                $guardian->forceFill([
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'phone' => $data['phone'],
                ])->save();

                $link->forceFill(['relationship' => $data['relationship']])->save();

                return ['guardian' => $guardian, 'phone_changed' => $phoneChanged];
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_PHONE)) {
                throw new RuntimeException('This number is already used by another account.');
            }

            throw $exception;
        }
    }

    private function filteredUsersQuery(AdminPatientFilterData $filters): Builder
    {
        $therapistMatcher = null;

        if (! blank($filters->therapistSearch)) {
            $term = '%'.$filters->therapistSearch.'%';
            $therapistMatcher = static function (Builder $tq) use ($term): void {
                $tq->where(function (Builder $inner) use ($term): void {
                    $inner->whereRaw('LOWER(users.first_name) LIKE LOWER(?)', [$term])
                        ->orWhereRaw('LOWER(users.last_name) LIKE LOWER(?)', [$term])
                        ->orWhereRaw("LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE LOWER(?)", [$term])
                        ->orWhereRaw('LOWER(users.email) LIKE LOWER(?)', [$term])
                        ->orWhere('users.phone', 'LIKE', $term);
                });
            };
        }

        $query = User::query()
            ->whereHas('patients', fn (Builder $q) => $q->withoutGlobalScopes())
            ->with([
                'patients' => function ($q) use ($therapistMatcher): void {
                    $q->withoutGlobalScopes()
                        ->with([
                            'therapist.therapistProfile',
                            'guardianLinks' => fn ($guardianLinks) => $guardianLinks
                                ->active()
                                ->with('guardianUser'),
                        ]);

                    // When filtering by therapist, only eager-load matching
                    // relationships so the table's patients->first() shows the
                    // therapist the admin searched for (not another link).
                    if ($therapistMatcher !== null) {
                        $q->whereHas('therapist', $therapistMatcher);
                    }
                },
            ])
            // Person-grain Case Status badge (any open injury across relationships).
            // Same predicate as Case Status filter / Open stat card.
            ->withExists([
                'patientInjuries as has_open_case' => static fn (Builder $injuryQuery) => $injuryQuery
                    ->where('status', 'active'),
            ]);

        if ($therapistMatcher !== null) {
            $query->whereHas('patients', function (Builder $pq) use ($therapistMatcher): void {
                $pq->withoutGlobalScopes()
                    ->whereHas('therapist', $therapistMatcher);
            });
        }

        // Case Status — person grain: any injuries.status = 'active'
        // (mirrors Physio pill predicate; Admin adapts to one-row-per-user).
        if ($filters->caseStatusFilter === 'open') {
            $this->constrainHasOpenCase($query);
        } elseif ($filters->caseStatusFilter === 'closed') {
            $this->constrainHasNoOpenCase($query);
        }

        // Account Status = users.is_active (auth-time source of truth).
        // Do not use patients.is_active: Patient::$is_active is a computed injury
        // accessor that shadows the column.
        if ($filters->accountStatusFilter === 'active') {
            $query->where('users.is_active', true);
        } elseif ($filters->accountStatusFilter === 'disabled') {
            $query->where('users.is_active', false);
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

    /**
     * Open case = at least one injury with status 'active' for this person.
     * Same clinical vocabulary as Physio PatientsList (active / on_hold / closed).
     */
    private function constrainHasOpenCase(Builder $query): Builder
    {
        return $query->whereHas(
            'patientInjuries',
            static fn (Builder $injuryQuery) => $injuryQuery->where('status', 'active'),
        );
    }

    private function constrainHasNoOpenCase(Builder $query): Builder
    {
        return $query->whereDoesntHave(
            'patientInjuries',
            static fn (Builder $injuryQuery) => $injuryQuery->where('status', 'active'),
        );
    }
}
