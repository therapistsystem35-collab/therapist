<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Core\Support\NameSearchService;
use App\Domains\PatientPortal\Support\TherapistPortalStatusResolver;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\Concerns\ConstrainsPatientOpenCases;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use App\Domains\Users\Support\UserPhoneComparableQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

class PhysioPatientListRepository
{
    use ConstrainsPatientOpenCases;

    /**
     * TTL (seconds) for the per-therapist active patient count cache.
     *
     * Intentionally short — correctness over performance at this scale.
     * Cache is also busted explicitly by PatientService and
     * UnlinkPatientFromTherapistAction on every create/deactivate/
     * reactivate/unlink. The TTL is just a safety net in case an
     * invalidation path is added later and forgotten.
     */
    public const ACTIVE_COUNT_TTL_SECONDS = 60;

    /**
     * Plain columns for physio patient list / picker / recent cards.
     * Excludes encrypted clinical/PII casts so list hydrates skip decrypt.
     *
     * @var list<string>
     */
    private const LIST_COLUMNS = [
        'patients.id',
        'patients.user_id',
        'patients.therapist_id',
        'patients.file_no',
        'patients.is_clinic_patient',
        'patients.is_private_patient',
        'patients.is_pinned',
        'patients.pinned_position',
        'patients.created_at',
        'patients.updated_at',
    ];

    /**
     * User columns needed by list / picker / recent cards (no encrypted address).
     *
     * @var list<string>
     */
    private const LIST_USER_COLUMNS = [
        'id',
        'first_name',
        'middle_name',
        'last_name',
        'phone',
        'email',
        'account_claimed_at',
        'portal_enabled_at',
    ];

    /**
     * Columns needed by Add Patient directory search payloads / scoring.
     * Intentionally excludes encrypted `address` and other unused attrs.
     *
     * @var list<string>
     */
    private const DIRECTORY_SEARCH_COLUMNS = [
        'id',
        'first_name',
        'middle_name',
        'last_name',
        'phone',
        'phone_normalized',
        'email',
        'date_of_birth',
        'gender',
        'role',
    ];

    public function __construct(
        private readonly NameSearchService $nameSearchService,
        private readonly TherapistPortalStatusResolver $therapistPortalStatusResolver,
    ) {}

    /**
     * Paginated patient list for the physio panel.
     *
     * Returns a CursorPaginator (NOT a Collection) because the list page
     * can hold thousands of rows per therapist and the previous unbounded
     * ->get() consumed unbounded memory. Cursor pagination uses a
     * keyset on patients.id, which stays O(log n) regardless of page
     * depth and is consistent under concurrent inserts.
     *
     * Critical query-construction details — do not reorder:
     *
     *  1. `->with('user')` is declared BEFORE the manual ->join('users')
     *     so Eloquent eager loads the relation via a separate query
     *     (2 queries total) instead of folding the join into the
     *     hydration step. This is what kills the previous N+1: every
     *     row no longer triggers a per-patient SELECT on users for
     *     name/phone/email display in the blade.
     *
     *  2. Narrow `select(LIST_COLUMNS)` is mandatory whenever we join `users`.
     *     Without a patients-prefixed select, `users.id` overwrites `patients.id`
     *     in the result set and Eloquent hydrates the wrong model (and the wrong
     *     foreign key for the eager-loaded user relation). The allowlist also
     *     skips encrypted clinical casts the list UI never shows.
     *
     *  3. Default (unfiltered) list orders pinned patients first by
     *     `pinned_position`, then `patients.id`. Filtered lists keep
     *     `orderBy('patients.id')` only. Cursors need a stable unique
     *     tiebreaker — `patients.id` always remains last in the order.
     *
     *  4. `$cursor` is passed in by the caller (the Livewire page) and
     *     forwarded as the 4th argument of cursorPaginate(). Letting
     *     cursorPaginate() pull it from the request would build the
     *     "next" URL from the current request path — inside a Livewire
     *     update that path already includes `/physio-dashboard/...`,
     *     so href-based Next links double the prefix and 404. Keeping
     *     the cursor in component state instead avoids URL generation
     *     entirely.
     */
    public function listForTherapist(
        int $therapistUserId,
        PhysioPatientListFilterData $filters = new PhysioPatientListFilterData,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator {
        $query = $this->buildFilteredPatientQuery($therapistUserId, $filters)
            ->select(self::LIST_COLUMNS)
            ->addSelect(['next_appointment_at' => DB::table('appointment_schedules')
                ->selectRaw("CONCAT(date, ' ', time)")
                ->whereColumn('patient_id', 'patients.id')
                ->where('therapist_id', $therapistUserId)
                ->where('status', 'scheduled')
                ->where(function ($query): void {
                    $now = now();
                    $query->where('date', '>', $now->toDateString())
                        ->orWhere(fn ($today) => $today->where('date', $now->toDateString())
                            ->where('time', '>=', $now->format('H:i:s')));
                })
                ->orderBy('date')->orderBy('time')->limit(1),
            ])
            ->with(['user:'.implode(',', self::LIST_USER_COLUMNS)])
            ->withExists([
                'injuries as has_open_case' => fn (Builder $injuryQuery) => $injuryQuery
                    ->whereIn('status', $this->openInjuryStatuses()),
            ]);

        if ($filters->isDefault()) {
            $query
                ->orderByDesc('patients.is_pinned')
                ->orderByRaw('patients.pinned_position ASC NULLS LAST')
                ->orderBy('patients.id');
        } else {
            $query->orderBy('patients.id');
        }

        return $query->cursorPaginate($perPage, ['*'], 'cursor', $cursor);
    }

    public function countForTherapist(
        int $therapistUserId,
        PhysioPatientListFilterData $filters = new PhysioPatientListFilterData,
    ): int {
        // Reuses the SAME builder as listForTherapist so the count and
        // the page rows can never drift apart (a copy-pasted second
        // filter chain would be a silent UI bug factory). We skip
        // select() / with() / orderBy() on purpose — count(*) ignores
        // them and the planner picks idx_patients_therapist_id.
        return $this->buildFilteredPatientQuery($therapistUserId, $filters)
            ->count();
    }

    /**
     * Shared builder for listForTherapist + countForTherapist.
     *
     * Returns an Eloquent query with the WHERE/JOIN clauses applied
     * but no SELECT, ORDER BY, or eager-load yet — the caller decides
     * whether they want hydrated rows (list) or a scalar count.
     */
    private function buildFilteredPatientQuery(
        int $therapistUserId,
        PhysioPatientListFilterData $filters,
    ): Builder {
        $query = Patient::query()
            ->where('patients.therapist_id', $therapistUserId)
            ->join('users', 'users.id', '=', 'patients.user_id');

        if ($filters->caseStatusFilter === 'open') {
            $this->constrainHasOpenCase($query);
        } elseif ($filters->caseStatusFilter === 'closed') {
            $this->constrainHasNoOpenCase($query);
        }

        $this->therapistPortalStatusResolver->applyFilter(
            $query,
            $filters->accountStatusFilter,
            'users.account_claimed_at',
        );

        if ($filters->practiceTypeFilter === 'clinic') {
            $query->where('patients.is_clinic_patient', true);
        } elseif ($filters->practiceTypeFilter === 'private') {
            $query->where('patients.is_private_patient', true);
        } elseif ($filters->practiceTypeFilter === 'both') {
            $query->where('patients.is_clinic_patient', true)
                ->where('patients.is_private_patient', true);
        }

        if (! blank($filters->search)) {
            $term = $filters->search;
            $like = '%'.$term.'%';
            $tier = $this->nameSearchService->resolveMatchingTier(
                $query,
                'users.',
                $term,
                includeMiddleName: true,
            );

            $query->where(function ($inner) use ($term, $like, $tier): void {
                if ($tier !== null) {
                    $this->nameSearchService->applyTier(
                        $inner,
                        'users.',
                        $term,
                        includeMiddleName: true,
                        tier: $tier,
                    );
                }

                $inner->orWhere('users.phone', 'like', $like)
                    ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE LOWER(?)", [$like]);
            });

            if ($tier !== null && $tier >= 2) {
                $this->nameSearchService->applyScoreOrdering(
                    $query,
                    'users.',
                    $term,
                    includeMiddleName: true,
                );
            }
        }

        return $query;
    }

    /**
     * Most-recently-created patients owned by the given therapist.
     *
     * Powers the dashboard "Recent Patients" panel. Always bounded by
     * `$limit`, never paginated — the dashboard never needs more than
     * a handful. Eager loads `user` to keep the blade free of N+1.
     */
    public function recentForTherapist(int $therapistUserId, int $limit = 5): Collection
    {
        return Patient::query()
            ->select(self::LIST_COLUMNS)
            ->with(['user:'.implode(',', self::LIST_USER_COLUMNS)])
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * SQL-bounded Add Patient directory search.
     *
     * Cost scales with match quality / `$limit`, not platform-wide
     * patient-role count. Callers pass `MAX_RESULTS + 1` so they can
     * detect the "too many" UI branch without hydrating the full set.
     *
     * Match rule mirrors PatientSearchService::matches — any one
     * criterion group may hit (phone OR name OR dob OR email).
     * Includes guardian-only patient-role users and legacy orphan
     * patients-row owners (same scope as phone-only search).
     *
     * @return Collection<int, User>
     */
    public function searchDirectoryUsers(
        string $searchPhone,
        string $searchFirst,
        string $searchLast,
        string $searchDob,
        string $searchEmail,
        bool $hasPhone,
        bool $hasName,
        int $limit,
    ): Collection {
        $limit = max(1, $limit);

        $hasSingleFirst = ! $hasName && $searchFirst !== '';
        $hasSingleLast = ! $hasName && $searchFirst === '' && $searchLast !== '';
        $hasAnyCriterion = $hasPhone
            || $hasName
            || $hasSingleFirst
            || $hasSingleLast
            || $searchDob !== ''
            || $searchEmail !== '';

        if (! $hasAnyCriterion) {
            return new Collection;
        }

        $query = $this->directoryCandidateQuery()
            ->select(self::DIRECTORY_SEARCH_COLUMNS)
            ->where(function (Builder $outer) use (
                $searchPhone,
                $searchFirst,
                $searchLast,
                $searchDob,
                $searchEmail,
                $hasPhone,
                $hasName,
                $hasSingleFirst,
                $hasSingleLast,
            ): void {
                if ($hasPhone) {
                    $outer->orWhere(function (Builder $phoneQuery) use ($searchPhone): void {
                        UserPhoneComparableQuery::applyPartialComparableMatch(
                            $phoneQuery,
                            $searchPhone,
                        );
                    });
                }

                if ($hasName) {
                    $outer->orWhere(function (Builder $nameQuery) use ($searchFirst, $searchLast): void {
                        $nameQuery
                            ->whereRaw('LOWER(first_name) LIKE ?', ['%'.$searchFirst.'%'])
                            ->whereRaw('LOWER(last_name) LIKE ?', ['%'.$searchLast.'%']);
                    });
                } elseif ($hasSingleFirst) {
                    $outer->orWhereRaw('LOWER(first_name) LIKE ?', ['%'.$searchFirst.'%']);
                } elseif ($hasSingleLast) {
                    $outer->orWhereRaw('LOWER(last_name) LIKE ?', ['%'.$searchLast.'%']);
                }

                if ($searchDob !== '') {
                    $outer->orWhereDate('date_of_birth', $searchDob);
                }

                if ($searchEmail !== '') {
                    $outer->orWhereRaw(
                        "LOWER(COALESCE(email, '')) LIKE ?",
                        ['%'.$searchEmail.'%'],
                    );
                }
            })
            ->limit($limit);

        return $query->get();
    }

    /**
     * Patient links owned by `$therapistUserId` for the given user IDs.
     *
     * @param  list<int>  $userIds
     * @return SupportCollection<int, Patient> keyed by user_id
     */
    public function patientsForTherapistByUserIds(int $therapistUserId, array $userIds): SupportCollection
    {
        if ($therapistUserId <= 0 || $userIds === []) {
            return collect();
        }

        return Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->whereIn('user_id', $userIds)
            ->select(['id', 'user_id', 'therapist_id'])
            ->get()
            ->keyBy(fn (Patient $patient): int => (int) $patient->user_id);
    }

    /**
     * Patient-role users plus legacy orphan patients-row owners.
     */
    public function directoryCandidateQuery(): Builder
    {
        return User::query()->where(function (Builder $builder): void {
            $builder->where('role', UserRole::Patient)
                ->orWhereIn('id', DB::table('patients')
                    ->whereNull('deleted_at')
                    ->select('user_id'));
        });
    }

    public function listOwnedForPicker(int $therapistUserId, int $limit = 150): SupportCollection
    {
        $limit = max(1, min($limit, 300));

        return Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->select(self::LIST_COLUMNS)
            ->with(['user:id,first_name,middle_name,last_name,phone'])
            ->join('users', 'users.id', '=', 'patients.user_id')
            ->orderBy('users.first_name')
            ->orderBy('users.last_name')
            ->orderBy('patients.id')
            ->limit($limit)
            ->get();
    }

    public function listOwnedPatientIdsByExactFullName(int $therapistUserId, string $fullName): array
    {
        $needle = mb_strtolower(trim($fullName));

        if ($needle === '') {
            return [];
        }

        return Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->select(self::LIST_COLUMNS)
            ->with('user:id,first_name,middle_name,last_name')
            ->get()
            ->filter(
                fn (Patient $patient): bool => mb_strtolower(trim($patient?->fullName() ?? '')) === $needle,
            )
            ->map(fn (Patient $patient): int => (int) $patient->id)
            ->values()
            ->all();
    }

    public function searchForTherapist(int $therapistUserId, string $term, int $limit = 10): SupportCollection
    {
        $term = trim($term);
        $termLower = strtolower($term);
        $digitTerm = (string) preg_replace('/\D/', '', $term);

        // Two distinct strategies depending on what the therapist typed.
        //
        // Phone-like input (digits, spaces, dashes, parens, leading +) is
        // routed entirely through PHP because `users.phone` is stored
        // encrypted via EncryptionCastForPatientPhone — a SQL LIKE on the
        // ciphertext can never produce a substring match. We load the
        // therapist-scoped patient set once and filter on the decrypted
        // value the cast hands back at hydration. The scope keeps the
        // candidate set bounded; phone search at this scale is O(n) over
        // a single therapist's patients, which is acceptable and far
        // simpler than maintaining a separate searchable index.
        //
        // Name-like input (anything containing letters) stays in SQL —
        // first_name / last_name are plaintext columns, the LIKE
        // expressions hit the same index path Filament uses for the list
        // page, and the cost is roughly identical to the prior implementation.
        $isPhoneSearch = strlen($digitTerm) >= 2
            && preg_match('/[a-zA-Z]/', $term) === 0;

        if ($isPhoneSearch) {
            $candidates = Patient::query()
                ->where('therapist_id', $therapistUserId)
                ->select(self::LIST_COLUMNS)
                ->with('user:id,first_name,middle_name,last_name,phone')
                ->get();

            return $candidates
                ->filter(function ($p) use ($digitTerm): bool {
                    $stored = (string) preg_replace('/\D/', '', (string) ($p->user?->phone ?? ''));

                    return $stored !== '' && str_contains($stored, $digitTerm);
                })
                ->take($limit)
                ->values();
        }

        $needle = '%'.$termLower.'%';

        return Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->select(self::LIST_COLUMNS)
            ->with('user:id,first_name,middle_name,last_name,phone')
            ->whereHas('user', function ($q) use ($needle): void {
                $q->whereRaw(
                    "LOWER(CONCAT(users.first_name, ' ', COALESCE(users.middle_name, ''), ' ', users.last_name)) LIKE ?",
                    [$needle],
                )
                    ->orWhereRaw(
                        "LOWER(CONCAT(users.first_name, ' ', users.last_name)) LIKE ?",
                        [$needle],
                    )
                    ->orWhereRaw('LOWER(users.first_name) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(users.last_name) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(users.middle_name) LIKE ?', [$needle]);
            })
            ->limit($limit)
            ->get();
    }
}
