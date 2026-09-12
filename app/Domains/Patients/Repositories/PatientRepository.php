<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\DTO\Patient\PatientHardDeleteSummary;
use App\Domains\Patients\DTO\Patient\PhysioPatientListFilterData;
use App\Domains\Patients\DTO\Patient\PendingFollowUpData;
use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\PatientPortal\Support\TherapistPortalStatusResolver;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\GuardianPatient;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Presenters\PatientPresenter;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Actions\AssignUserRoleAction;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Interface\Services\INameSearchService;
use App\Domains\Users\Models\User;
use App\Domains\Patients\Support\PatientUniqueConstraint;
use App\Domains\Users\Support\UserCredentialGuard;
use App\Domains\Users\Support\UserPhoneComparableQuery;
use App\Domains\Users\Support\UserPhoneNormalized;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Carbon;
use RuntimeException;

class PatientRepository implements IPatientRepository
{
    public const PENDING_FOLLOW_UP_DAYS = 30;

    /** @var list<string> */
    private const OPEN_INJURY_STATUSES = ['active', 'on_hold'];

    public function __construct(
        private readonly INameSearchService $nameSearchService,
        private readonly TherapistPortalStatusResolver $therapistPortalStatusResolver,
        private readonly AssignUserRoleAction $assignUserRole,
    ) {}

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
     * TTL (seconds) for the system-wide "users that own a patient row"
     * list used by the Add Patient search modal. Short on purpose —
     * any therapist creating a patient busts it explicitly, so this is
     * only the safety-net upper bound.
     */
    public const PATIENT_USER_LIST_TTL_SECONDS = 120;

    /**
     * Cache key for the system-wide patient user list.
     *
     * NOTE: this cache stores decrypted Eloquent User models — Laravel
     * serializes the model AFTER the encrypted-cast accessor has
     * already run. Acceptable on trusted same-host Redis; revisit if
     * Redis ever moves to an external host.
     */
    public const PATIENT_USER_LIST_KEY = 'system:patients_user_list';

    /**
     * Cache key for the per-therapist active patient count.
     *
     * Shared between this repository (which writes the cache) and
     * PatientService / UnlinkPatientFromTherapistAction (which bust it
     * on mutation). Always use this helper — never inline the key.
     */
    public static function openCaseCountKey(int $therapistUserId): string
    {
        return "therapist:{$therapistUserId}:open_case_count";
    }

    public static function closedCaseCountKey(int $therapistUserId): string
    {
        return "therapist:{$therapistUserId}:closed_case_count";
    }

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
     *  2. `->select('patients.*')` is mandatory whenever we join `users`.
     *     Without it `users.id` overwrites `patients.id` in the result
     *     set and Eloquent hydrates the wrong model (and the wrong
     *     foreign key for the eager-loaded user relation).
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
        PhysioPatientListFilterData $filters = new PhysioPatientListFilterData(),
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator {
        $query = $this->buildFilteredPatientQuery($therapistUserId, $filters)
            ->select('patients.*')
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
            ->with('user')
            ->withExists([
                'injuries as has_open_case' => static fn (Builder $injuryQuery) => $injuryQuery
                    ->whereIn('status', self::OPEN_INJURY_STATUSES),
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
        PhysioPatientListFilterData $filters = new PhysioPatientListFilterData(),
    ): int {
        // Reuses the SAME builder as listForTherapist so the count and
        // the page rows can never drift apart (a copy-pasted second
        // filter chain would be a silent UI bug factory). We skip
        // select() / with() / orderBy() on purpose — count(*) ignores
        // them and the planner picks idx_patients_therapist_id.
        return $this->buildFilteredPatientQuery($therapistUserId, $filters)
            ->count();
    }

    public function dailyCreatedSeriesForTherapist(int $therapistUserId, Carbon $from, Carbon $to): array
    {
        $rows = Patient::query()
            ->withTrashed()
            ->where('therapist_id', $therapistUserId)
            ->whereBetween(DB::raw('DATE(created_at)'), [$from->toDateString(), $to->toDateString()])
            ->selectRaw('DATE(created_at) AS activity_date, COUNT(*) AS total')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('activity_date')
            ->get();

        $indexed = [];

        foreach ($rows as $row) {
            $indexed[Carbon::parse((string) $row->activity_date)->toDateString()] = (int) $row->total;
        }

        return $indexed;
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
            ->with('user')
            ->where('therapist_id', $therapistUserId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Return the oldest overdue open cases for one therapist.
     *
     * Qualification stays in PostgreSQL: a case is pending when it is active/on-hold
     * and has no therapist-owned workout session on or after the 30-day cutoff. The
     * NOT EXISTS predicate deliberately includes cases that have never had a session.
     *
     * @return SupportCollection<int, PendingFollowUpData>
     */
    public function findPendingFollowUpsForTherapist(
        int $therapistUserId,
        int $limit = 6,
    ): SupportCollection {
        return $this->mapPendingFollowUps(
            $this->pendingFollowUpsQuery($therapistUserId)
                ->limit(max(1, $limit))
                ->get(),
        );
    }

    public function findAllPendingFollowUpsForTherapist(int $therapistUserId): SupportCollection
    {
        return $this->mapPendingFollowUps(
            $this->pendingFollowUpsQuery($therapistUserId)->get(),
        );
    }

    private function pendingFollowUpsQuery(int $therapistUserId): Builder
    {
        $cutoff = Carbon::today()
            ->subDays(self::PENDING_FOLLOW_UP_DAYS)
            ->toDateString();

        return Patient::query()
            ->select('patients.*')
            ->selectRaw('injuries.id AS pending_follow_up_case_id')
            ->selectRaw('injuries.title AS pending_follow_up_case_title')
            ->selectRaw('injuries.status AS pending_follow_up_case_status')
            ->selectSub(
                WorkoutSession::query()
                    ->selectRaw('MAX(workout_sessions.session_date)')
                    ->whereColumn('workout_sessions.injury_id', 'injuries.id')
                    ->where('workout_sessions.therapist_id', $therapistUserId),
                'pending_follow_up_last_session_date',
            )
            ->join('injuries', function ($join): void {
                $join->on('injuries.user_id', '=', 'patients.user_id')
                    ->on('injuries.therapist_id', '=', 'patients.therapist_id');
            })
            ->with('user')
            ->where('patients.therapist_id', $therapistUserId)
            ->whereIn('injuries.status', self::OPEN_INJURY_STATUSES)
            ->whereNotExists(function ($query) use ($therapistUserId, $cutoff): void {
                $query->selectRaw('1')
                    ->from('workout_sessions as recent_sessions')
                    ->whereColumn('recent_sessions.injury_id', 'injuries.id')
                    ->where('recent_sessions.therapist_id', $therapistUserId)
                    ->where('recent_sessions.session_date', '>=', $cutoff);
            })
            ->orderByRaw('pending_follow_up_last_session_date ASC NULLS FIRST')
            ->orderBy('injuries.id');
    }

    /**
     * @param  Collection<int, Patient>  $patients
     * @return SupportCollection<int, PendingFollowUpData>
     */
    private function mapPendingFollowUps(Collection $patients): SupportCollection
    {
        return $patients->toBase()
            ->map(static function (Patient $patient): PendingFollowUpData {
                $lastSessionDate = filled($patient->pending_follow_up_last_session_date)
                    ? CarbonImmutable::parse((string) $patient->pending_follow_up_last_session_date)->startOfDay()
                    : null;

                return new PendingFollowUpData(
                    patientId: (int) $patient->id,
                    patientName: PatientPresenter::fullName($patient),
                    patientInitials: PatientPresenter::initials($patient),
                    caseId: (int) $patient->pending_follow_up_case_id,
                    caseTitle: trim((string) $patient->pending_follow_up_case_title),
                    caseStatus: (string) $patient->pending_follow_up_case_status,
                    lastSessionDate: $lastSessionDate,
                    daysSinceLastSession: $lastSessionDate !== null
                        ? (int) $lastSessionDate->diffInDays(CarbonImmutable::today())
                        : null,
                );
            });
    }

    public function findByOwningTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        return Patient::query()
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    private function constrainHasOpenCase(Builder $query): Builder
    {
        return $query->whereHas(
            'injuries',
            static fn (Builder $injuryQuery) => $injuryQuery->whereIn('status', self::OPEN_INJURY_STATUSES),
        );
    }

    private function constrainHasNoOpenCase(Builder $query): Builder
    {
        return $query->whereDoesntHave(
            'injuries',
            static fn (Builder $injuryQuery) => $injuryQuery->whereIn('status', self::OPEN_INJURY_STATUSES),
        );
    }

    public function countOpenCasesForTherapist(int $therapistUserId): int
    {
        return (int) Cache::remember(
            self::openCaseCountKey($therapistUserId),
            self::ACTIVE_COUNT_TTL_SECONDS,
            fn (): int => $this->constrainHasOpenCase(
                Patient::query()->where('therapist_id', $therapistUserId),
            )->count(),
        );
    }

    public function countOpenCasesForTherapistAsOf(int $therapistUserId, CarbonInterface $asOf): int
    {
        $asOfDate = $asOf->toDateString();
        $asOfEnd = Carbon::parse($asOf->toDateTimeString())->endOfDay();

        return Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->where('created_at', '<=', $asOfEnd)
            ->whereHas(
                'injuries',
                static function (Builder $injuryQuery) use ($asOfDate): void {
                    $injuryQuery
                        ->whereDate('injury_date', '<=', $asOfDate)
                        ->where(static function (Builder $openOnDate) use ($asOfDate): void {
                            $openOnDate
                                ->whereNull('end_date')
                                ->orWhereDate('end_date', '>', $asOfDate);
                        });
                },
            )
            ->count();
    }

    public function countPatientsWithOpenCaseDuring(
        int $therapistUserId,
        CarbonInterface $from,
        CarbonInterface $to,
    ): int {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        return Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->whereHas(
                'injuries',
                static function (Builder $injuryQuery) use ($fromDate, $toDate): void {
                    $injuryQuery
                        ->whereDate('injury_date', '<=', $toDate)
                        ->where(static function (Builder $stillOpenOrClosedAfterStart) use ($fromDate): void {
                            $stillOpenOrClosedAfterStart
                                ->whereNull('end_date')
                                ->orWhereDate('end_date', '>=', $fromDate);
                        });
                },
            )
            ->count();
    }

    public function countClosedCasesForTherapist(int $therapistUserId): int
    {
        return (int) Cache::remember(
            self::closedCaseCountKey($therapistUserId),
            self::ACTIVE_COUNT_TTL_SECONDS,
            fn (): int => $this->constrainHasNoOpenCase(
                Patient::query()->where('therapist_id', $therapistUserId),
            )->count(),
        );
    }


    public function allUsersWithPatients(): Collection
    {
        return Cache::remember(
            self::PATIENT_USER_LIST_KEY,
            self::PATIENT_USER_LIST_TTL_SECONDS,
            function (): Collection {
                // All patient-role accounts — includes guardian-only users
                // created via GuardianService (role=patient, no patients
                // row of their own). The previous whereHas('patient')
                // scope excluded those rows; phone search still found them
                // via userByNormalizedPhone() but name/email/DOB did not.
                $users = User::query()
                    ->where('role', UserRole::Patient)
                    ->get();

                $existingIds = $users->pluck('id');

                // Legacy fallback: users referenced by a non-deleted
                // patients row but missing the patient role assignment.
                $orphanUserIds = DB::table('patients')
                    ->whereNull('deleted_at')
                    ->when(
                        $existingIds->isNotEmpty(),
                        fn ($query) => $query->whereNotIn('user_id', $existingIds),
                    )
                    ->distinct()
                    ->pluck('user_id');

                if ($orphanUserIds->isNotEmpty()) {
                    $users = $users->merge(
                        User::query()->whereIn('id', $orphanUserIds)->get(),
                    );
                }

                return $users;
            },
        );
    }

    public function searchDropdown(int $therapistUserId, ?string $term = null, int $limit = 5): SupportCollection
    {
        // Dropdown widget feed: searches ALL users with role='patient' across
        // the whole system (NOT scoped to this therapist's patients). The
        // therapist scope is applied only to the file_no / patient_id /
        // is_my_patient correlated subqueries so we can flag and route each
        // result properly. Soft-deleted patients are excluded everywhere.
        $query = DB::table('users')
            ->where('users.role', UserRole::Patient->value)
            ->select([
                'users.id',
                'users.first_name',
                'users.middle_name',
                'users.last_name',
                'users.phone',
                'users.email',
                'users.date_of_birth',
                'users.gender',
            ])
            ->selectRaw(
                '(SELECT p.file_no FROM patients p WHERE p.user_id = users.id AND p.therapist_id = ? AND p.deleted_at IS NULL LIMIT 1) as file_no',
                [$therapistUserId],
            )
            ->selectRaw(
                '(SELECT p.id FROM patients p WHERE p.user_id = users.id AND p.therapist_id = ? AND p.deleted_at IS NULL LIMIT 1) as patient_id',
                [$therapistUserId],
            )
            ->selectRaw(
                'EXISTS(SELECT 1 FROM patients p WHERE p.user_id = users.id AND p.therapist_id = ? AND p.deleted_at IS NULL) as is_my_patient',
                [$therapistUserId],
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
        return Patient::query()
            ->with('user')
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function listActiveGuardianLinksForPatient(int $patientId): SupportCollection
    {
        if ($patientId <= 0) {
            return collect();
        }

        return GuardianPatient::query()
            ->active()
            ->where('patient_id', $patientId)
            ->with('guardianUser')
            ->orderBy('created_at')
            ->get();
    }

    public function firstActiveGuardianLinkForPatient(int $patientId): ?GuardianPatient
    {
        if ($patientId <= 0) {
            return null;
        }

        return GuardianPatient::query()
            ->active()
            ->where('patient_id', $patientId)
            ->with('guardianUser')
            ->orderBy('created_at')
            ->first();
    }

    public function therapistLinkExists(
        int $userId,
        int $therapistUserId,
        bool $withoutGlobalScopes = false,
    ): bool {
        $query = $withoutGlobalScopes
            ? Patient::withoutGlobalScopes()
            : Patient::query();

        return $query
            ->where('user_id', $userId)
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    public function therapistOwnsPatient(int $patientId, int $therapistUserId): bool
    {
        if ($patientId <= 0 || $therapistUserId <= 0) {
            return false;
        }

        return Patient::query()
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->exists();
    }

    public function patientUserEmailExists(string $email): bool
    {
        return User::query()->where('email', $email)->exists();
    }

    public function patientFileNoExists(string $fileNo): bool
    {
        return Patient::query()->where('file_no', $fileNo)->exists();
    }

    /**
     * SQL `hashtext()` key for {@see acquireFileNoGenerationLock()}.
     * Must stay in sync with any lock-held proof tests.
     */
    public const FILE_NO_GENERATION_LOCK_KEY = 'patients_file_no_generation';

    public function acquireFileNoGenerationLock(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        // Key derived in SQL (hashtext) — never PHP crc32 — so app and tests share one keyspace.
        DB::statement("SELECT pg_advisory_xact_lock(hashtext('patients_file_no_generation'))");
    }

    public function generateFileNo(): string
    {
        $baseQuery = fn () => DB::table('patients')->where('file_no', 'like', 'P-%');

        $latest = match (DB::connection()->getDriverName()) {
            'pgsql' => $baseQuery()
                ->orderByRaw('CAST(SUBSTRING(file_no FROM 3) AS INTEGER) DESC')
                ->value('file_no'),
            default => $baseQuery()
                ->orderByRaw('CAST(SUBSTR(file_no, 3) AS INTEGER) DESC')
                ->value('file_no'),
        };

        if (blank($latest)) {
            return 'P-0001';
        }

        $number = (int) substr((string) $latest, 2);
        $next = $number + 1;

        return 'P-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function findOrRestoreTherapistLink(int $userId, int $therapistUserId): ?Patient
    {
        $patient = Patient::withTrashed()
            ->where('user_id', $userId)
            ->where('therapist_id', $therapistUserId)
            ->first();

        if ($patient === null) {
            return null;
        }

        if ($patient->trashed()) {
            $patient->restore();
        }

        return $patient;
    }

    public function createPatientUser(array $attributes): User
    {
        $phone = trim((string) ($attributes['phone'] ?? ''));
        $phone = $phone !== '' ? $phone : null;
        $attributes['phone'] = $phone;

        $email = trim((string) ($attributes['email'] ?? ''));
        $email = $email !== '' ? $email : null;
        $attributes['email'] = $email;

        $existing = null;

        if ($phone !== null) {
            $comparable = UserPhoneNormalized::fromRawPhone($phone);

            if ($comparable !== null) {
                $existing = User::query()->where('phone_normalized', $comparable)->first();

                if ($existing === null) {
                    // Temporary migration-to-backfill fallback; remove after production is fully backfilled.
                    $existing = UserPhoneComparableQuery::firstNullComparableMatch(
                        User::query(),
                        $comparable,
                    );
                }
            }

            if ($existing === null) {
                $existing = User::query()->where('phone', $phone)->first();
            }
        }

        if ($existing !== null) {
            return $existing;
        }

        if ($phone !== null && UserCredentialGuard::phoneIsReserved($phone)) {
            throw new RuntimeException(PatientUniqueConstraint::phoneAlreadyRegisteredMessage());
        }

        if ($email !== null && UserCredentialGuard::emailIsReserved($email)) {
            throw new RuntimeException(PatientUniqueConstraint::emailAlreadyRegisteredMessage());
        }

        $attributes['password'] = Hash::make((string) $attributes['password']);
        unset($attributes['role']);

        try {
            return DB::transaction(function () use ($attributes): User {
                $user = User::create($attributes);
                $this->assignUserRole->execute($user, UserRole::Patient);

                return $user;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_PHONE) && $phone !== null) {
                $winner = User::query()->where('phone', $phone)->first();

                if ($winner !== null) {
                    return $winner;
                }

                throw new RuntimeException(PatientUniqueConstraint::phoneAlreadyRegisteredMessage());
            }

            if (PatientUniqueConstraint::is($exception, PatientUniqueConstraint::USERS_EMAIL)) {
                throw new RuntimeException(PatientUniqueConstraint::emailAlreadyRegisteredMessage());
            }

            throw $exception;
        }
    }

    public function createPatientRecord(array $attributes): Patient
    {
        try {
            // Nested transaction → savepoint when already inside createForTherapist's
            // DB::transaction(). Postgres aborts the whole txn on 23505 unless the
            // failed INSERT is isolated to a savepoint we can roll back.
            return DB::transaction(fn (): Patient => Patient::create($attributes));
        } catch (UniqueConstraintViolationException $exception) {
            if (! PatientUniqueConstraint::is($exception, PatientUniqueConstraint::PATIENTS_USER_THERAPIST)) {
                throw $exception;
            }

            $existing = $this->findOrRestoreTherapistLink(
                (int) $attributes['user_id'],
                (int) $attributes['therapist_id'],
            );

            if ($existing === null) {
                throw $exception;
            }

            return $existing;
        }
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

    public function listOwnedForPicker(int $therapistUserId, int $limit = 150): SupportCollection
    {
        $limit = max(1, min($limit, 300));

        return Patient::query()
            ->where('therapist_id', $therapistUserId)
            ->with('user:id,first_name,middle_name,last_name,phone')
            ->join('users', 'users.id', '=', 'patients.user_id')
            ->orderBy('users.first_name')
            ->orderBy('users.last_name')
            ->orderBy('patients.id')
            ->select('patients.*')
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
            ->with('user:id,first_name,middle_name,last_name')
            ->get()
            ->filter(
                fn (Patient $patient): bool => mb_strtolower(trim(PatientPresenter::fullName($patient))) === $needle,
            )
            ->map(fn (Patient $patient): int => (int) $patient->id)
            ->values()
            ->all();
    }

    public function searchForTherapist(int $therapistUserId, string $term, int $limit = 10): SupportCollection
    {
        $term      = trim($term);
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

    public function hasClinicalData(int $patientId): bool
    {
        return ! $this->describeRelationshipClinicalData($patientId)->isEmpty();
    }

    public function hasActiveInjury(int $patientId): bool
    {
        if ($patientId <= 0) {
            return false;
        }

        return Patient::query()
            ->whereKey($patientId)
            ->whereHas(
                'injuries',
                static fn (Builder $injuryQuery): Builder => $injuryQuery->where('status', 'active'),
            )
            ->exists();
    }

    public function describeRelationshipClinicalData(int $patientId): RelationshipClinicalDataCounts
    {
        $patient = Patient::query()->find($patientId);

        if ($patient === null) {
            return new RelationshipClinicalDataCounts;
        }

        $therapistUserId = (int) $patient->therapist_id;

        if ($therapistUserId === 0) {
            return new RelationshipClinicalDataCounts;
        }

        $injuryQuery = Injury::query()
            ->where('user_id', $patient->user_id)
            ->where('therapist_id', $therapistUserId);

        $caseCount = (clone $injuryQuery)->count();

        $sessionCount = WorkoutSession::query()
            ->whereIn('injury_id', (clone $injuryQuery)->select('id'))
            ->count();

        return new RelationshipClinicalDataCounts(
            cases: $caseCount,
            sessions: $sessionCount,
        );
    }

    public function assertUnlinkAllowed(int $patientId): void
    {
        $patient = Patient::query()->findOrFail($patientId);

        $user = User::query()->find($patient->user_id);

        $hasClaimedAccount = (bool) $user?->hasClaimedAccount();
        $clinicalCounts = $this->describeRelationshipClinicalData($patientId);

        if ($hasClaimedAccount && $clinicalCounts->isEmpty()) {
            throw new PatientHasClaimedAccountException;
        }

        if (! $clinicalCounts->isEmpty()) {
            throw new PatientHasClinicalDataException(new RelationshipClinicalDataCounts(
                cases: $clinicalCounts->cases,
                sessions: $clinicalCounts->sessions,
                hasClaimedAccount: $hasClaimedAccount,
            ));
        }
    }

    public function userHasAnyRelationshipClinicalData(int $userId): bool
    {
        $patientIds = Patient::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->pluck('id');

        foreach ($patientIds as $patientId) {
            if ($this->hasClinicalData((int) $patientId)) {
                return true;
            }
        }

        return false;
    }

    public function userHasActivePatientLinks(int $userId): bool
    {
        return Patient::query()
            ->where('user_id', $userId)
            ->exists();
    }

    public function buildHardDeleteSummary(int $userId): PatientHardDeleteSummary
    {
        $patientIds = Patient::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->pluck('id');

        $injuryIds = Injury::query()
            ->where('user_id', $userId)
            ->pluck('id');

        $sessionIds = WorkoutSession::query()
            ->whereIn('injury_id', $injuryIds)
            ->pluck('id');

        $exerciseIds = DB::table('session_exercise')
            ->whereIn('session_id', $sessionIds)
            ->pluck('exercise_id')
            ->unique();

        $guardianOfPatientIds = GuardianPatient::query()
            ->active()
            ->where('guardian_user_id', $userId)
            ->pluck('patient_id');

        $soleGuardianOfOthersCount = $guardianOfPatientIds->isEmpty() ? 0 : GuardianPatient::query()
            ->active()
            ->whereIn('patient_id', $guardianOfPatientIds)
            ->select('patient_id')
            ->groupBy('patient_id')
            ->havingRaw('COUNT(*) = 1')
            ->get()
            ->count();

        return new PatientHardDeleteSummary(
            userId: $userId,
            relationshipCount: $patientIds->count(),
            injuries: $injuryIds->count(),
            sessions: $sessionIds->count(),
            patientDocuments: DB::table('patient_document')->where('user_id', $userId)->count(),
            injuryDocuments: DB::table('injury_documents')->whereIn('injury_id', $injuryIds)->count(),
            sessionDocuments: DB::table('session_documents')->whereIn('session_id', $sessionIds)->count(),
            exerciseDocuments: DB::table('exercise_documents')->whereIn('exercise_id', $exerciseIds)->count(),
            formEntries: DB::table('form_entries')->where('patient_user_id', $userId)->count(),
            appointmentSchedules: DB::table('appointment_schedules')->whereIn('patient_id', $patientIds)->count(),
            medicalHistory: DB::table('medical_history')->where('user_id', $userId)->count(),
            medicationHistory: DB::table('medication_history')->where('user_id', $userId)->count(),
            surgicalHistory: DB::table('surgical_history')->where('user_id', $userId)->count(),
            previousRehabilitation: DB::table('previous_rehabilation')->where('user_id', $userId)->count(),
            guardianOfOthersCount: $guardianOfPatientIds->count(),
            soleGuardianOfOthersCount: $soleGuardianOfOthersCount,
            reminders: DB::table('reminders')->where('user_id', $userId)->count(),
            notifications: DB::table('notifications')
                ->where('user_id', $userId)
                ->orWhere('from_user_id', $userId)
                ->orWhere('to_user_id', $userId)
                ->count(),
            accountActivationTokens: DB::table('account_activation_tokens')->where('user_id', $userId)->count(),
        );
    }
}
