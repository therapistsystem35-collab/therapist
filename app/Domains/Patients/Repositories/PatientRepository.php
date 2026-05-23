<?php

declare(strict_types=1);

namespace App\Domains\Patients\Repositories;

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PatientRepository implements IPatientRepository
{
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
        int $therapistProfileId,
        ?string $search = null,
        ?string $status = null,
        int $perPage = 20,
        ?Cursor $cursor = null,
    ): CursorPaginator {
        return $this->buildFilteredPatientQuery($therapistProfileId, $search, $status)
            ->with('user')
            ->select('patients.*')
            ->orderBy('patients.id')
            ->cursorPaginate($perPage, ['*'], 'cursor', $cursor);
    }

    public function countForTherapist(
        int $therapistProfileId,
        ?string $search = null,
        ?string $status = null,
    ): int {
        // Reuses the SAME builder as listForTherapist so the count and
        // the page rows can never drift apart (a copy-pasted second
        // filter chain would be a silent UI bug factory). We skip
        // select() / with() / orderBy() on purpose — count(*) ignores
        // them and the planner picks idx_patients_therapist_id.
        return $this->buildFilteredPatientQuery($therapistProfileId, $search, $status)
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
        int $therapistProfileId,
        ?string $search,
        ?string $status,
    ): \Illuminate\Database\Eloquent\Builder {
        return Patient::query()
            ->where('patients.therapist_id', $therapistProfileId)
            ->join('users', 'users.id', '=', 'patients.user_id')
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
                        ->orWhereRaw("LOWER(COALESCE(users.email, '')) LIKE LOWER(?)", [$term]);
                });
            })
            ->when($status === 'active', fn ($q) => $q->where('patients.is_active', true))
            ->when($status === 'inactive', fn ($q) => $q->where('patients.is_active', false));
    }

    /**
     * Most-recently-created patients owned by the given therapist.
     *
     * Powers the dashboard "Recent Patients" panel. Always bounded by
     * `$limit`, never paginated — the dashboard never needs more than
     * a handful. Eager loads `user` to keep the blade free of N+1.
     */
    public function recentForTherapist(int $therapistProfileId, int $limit = 5): Collection
    {
        return Patient::query()
            ->with('user')
            ->where('therapist_id', $therapistProfileId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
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
