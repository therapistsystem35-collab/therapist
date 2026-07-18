<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\DTO\Patient\RelationshipClinicalDataCounts;
use App\Domains\Patients\Exceptions\PatientHasClaimedAccountException;
use App\Domains\Patients\Exceptions\PatientHasClinicalDataException;
use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Interface\Services\INameSearchService;
use App\Domains\Users\Models\User;
use App\Domains\Patients\Support\PatientUniqueConstraint;
use App\Domains\Users\Support\UserCredentialGuard;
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
    public function __construct(
        private readonly INameSearchService $nameSearchService,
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
    public static function activePatientCountKey(int $therapistUserId): string
    {
        return "therapist:{$therapistUserId}:active_patient_count";
    }

    public static function inactivePatientCountKey(int $therapistUserId): string
    {
        return "therapist:{$therapistUserId}:inactive_patient_count";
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
     *  3. `->orderBy('patients.id')` is required for cursor pagination.
     *     Cursors need a stable, unique sort column; non-unique sorts
     *     (e.g. by users.last_name) produce inconsistent pages when
     *     rows tie. Alphabetical sort can be added in future ONLY as a
     *     secondary ordering with patients.id as the tiebreaker.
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
        ?string $search = null,
        ?string $status = null,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator {
        return $this->buildFilteredPatientQuery($therapistUserId, $search, $status)
            ->with('user')
            ->select('patients.*')
            ->orderBy('patients.id')
            ->cursorPaginate($perPage, ['*'], 'cursor', $cursor);
    }

    public function countForTherapist(
        int $therapistUserId,
        ?string $search = null,
        ?string $status = null,
    ): int {
        // Reuses the SAME builder as listForTherapist so the count and
        // the page rows can never drift apart (a copy-pasted second
        // filter chain would be a silent UI bug factory). We skip
        // select() / with() / orderBy() on purpose — count(*) ignores
        // them and the planner picks idx_patients_therapist_id.
        return $this->buildFilteredPatientQuery($therapistUserId, $search, $status)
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
        ?string $search,
        ?string $status,
    ): \Illuminate\Database\Eloquent\Builder {
        $query = Patient::query()
            ->where('patients.therapist_id', $therapistUserId)
            ->join('users', 'users.id', '=', 'patients.user_id')
            ->when(
                $status === 'active',
                fn ($q) => $q->whereHas('injuries', fn ($injuryQuery) => $injuryQuery->where('status', 'active')),
            )
            ->when(
                $status === 'inactive',
                fn ($q) => $q->whereDoesntHave('injuries', fn ($injuryQuery) => $injuryQuery->where('status', 'active')),
            );

        if (! blank($search)) {
            $term = $search;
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

    public function findByOwningTherapist(int $patientId, int $therapistUserId): ?Patient
    {
        return Patient::query()
            ->whereKey($patientId)
            ->where('therapist_id', $therapistUserId)
            ->first();
    }

    public function countActiveForTherapist(int $therapistUserId): int
    {
        // Redis-backed cache. The dashboard hits this on every load,
        // and the underlying COUNT(*) is the only query the panel
        // actually needs to repeat at sub-second cadence. TTL is short
        // (60s) and the key is also explicitly invalidated by the
        // Service / Action layer on every create / activate / deactivate
        // / unlink, so the cache cannot serve a stale number across a
        // mutation in the same request cycle.
        return (int) Cache::remember(
            self::activePatientCountKey($therapistUserId),
            self::ACTIVE_COUNT_TTL_SECONDS,
            fn (): int => Patient::query()
                ->where('therapist_id', $therapistUserId)
                ->whereHas('injuries', fn ($injuryQuery) => $injuryQuery->where('status', 'active'))
                ->count(),
        );
    }

    public function countInactiveForTherapist(int $therapistUserId): int
    {
        // Same caching contract as countActiveForTherapist — the two
        // counts feed sibling stat cards on the physio patients list
        // page and must invalidate together. The TTL safety-net is
        // shared (ACTIVE_COUNT_TTL_SECONDS) so both keys age out at
        // the same cadence even if a future mutation path forgets to
        // bust one of them explicitly.
        return (int) Cache::remember(
            self::inactivePatientCountKey($therapistUserId),
            self::ACTIVE_COUNT_TTL_SECONDS,
            fn (): int => Patient::query()
                ->where('therapist_id', $therapistUserId)
                ->whereDoesntHave('injuries', fn ($injuryQuery) => $injuryQuery->where('status', 'active'))
                ->count(),
        );
    }

    /**
     * Full system list of `users` rows that own (or have ever owned) a
     * patients row. Powers the Add Patient search modal in the physio
     * panel — that flow needs to scan every existing patient-user once,
     * then filter in-memory across fuzzy phone/name/DOB/email criteria
     * the SQL layer cannot express cleanly.
     *
     * Cached in Redis because:
     *  1. The set changes only when a brand-new patient is created
     *     (rare relative to search frequency).
     *  2. Every therapist hitting the modal repeats the same query.
     *
     * Cache key is busted from PatientService::createForTherapist().
     * TTL is short on purpose — if invalidation is ever missed, the
     * worst case is a 2-minute window where a newly created patient
     * does not yet appear in the search.
     *
     * Includes the legacy fallback against `patients.user_id` for
     * deployments where the User → Patient hasOne relation cannot
     * be eager-loaded (e.g. soft-deleted patient rows would otherwise
     * hide their owning user); the second query only fires when the
     * first returned zero rows.
     */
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

        $existing = $phone !== null
            ? User::query()->where('phone', $phone)->first()
            : null;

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
                $user->assignRole(UserRole::Patient);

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

        if ($user?->hasClaimedAccount()) {
            throw new PatientHasClaimedAccountException;
        }

        $clinicalCounts = $this->describeRelationshipClinicalData($patientId);

        if (! $clinicalCounts->isEmpty()) {
            throw new PatientHasClinicalDataException($clinicalCounts);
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
}
