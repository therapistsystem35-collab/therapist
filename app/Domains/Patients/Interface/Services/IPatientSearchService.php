<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Users\Models\User;

interface IPatientSearchService
{
    /**
     * Fuzzy-search the system-wide patient/user list for the
     * "Add Patient" modal in the physio panel.
     *
     * Returns a terminal-state payload mirroring the shape that the
     * Livewire page reads back into its own component state. The
     * Filament page stays a thin coordinator — every business rule
     * (field-count gate, phone normalisation, candidate scoring,
     * 20-row cap, "already mine" precomputation) lives in this
     * service.
     *
     * @param  array{
     *     phone: string,
     *     firstName: string,
     *     lastName: string,
     *     dob: string,
     *     email: string,
     * }  $criteria  Raw form values straight off the page; the
     *               service normalises and trims internally.
     * @param  int  $therapistProfileId  The authenticated therapist's
     *              `therapist_profiles.id` (not the user_id). Used to
     *              precompute the `already_mine` flag and the
     *              `profile_url` deep link on every result card.
     * @return array{
     *     state: 'idle'|'results'|'toomany'|'notfound',
     *     results: list<array{
     *         encrypted_user_id: string,
     *         full_name: string,
     *         initials: string,
     *         phone: ?string,
     *         email: ?string,
     *         dob: ?string,
     *         already_mine: bool,
     *         profile_url: ?string,
     *     }>,
     *     too_many: bool,
     * }
     */
    public function search(array $criteria, int $therapistProfileId): array;

    /**
     * Find any users row whose phone normalises to the same digit
     * sequence as `$phone`, or `null` if none exists.
     *
     * Used as a defence-in-depth duplicate-phone gate by the Add
     * Patient modal:
     *
     *   1. As a last-line fallback inside `search()` when the cached
     *      candidate set (system:patients_user_list, 2 min TTL) misses
     *      a row that actually exists — the cache can drift if a row
     *      was created outside `PatientService::createForTherapist()`,
     *      or if a previous invalidation was missed.
     *
     *   2. As a hard-stop guard inside the page's `createNewPatient()`,
     *      so a stale-cache miss cannot result in a duplicate `users`
     *      row (or a silent attach of a fresh patient row to an
     *      unrelated existing user via the `createPatientUser()`
     *      phone-dedup branch in `PatientService`).
     *
     * Compares NORMALISED digits on both sides (`/\D+/` stripped) so
     * historical / hand-entered values like "+961 81 995 013",
     * "0096181995013", or "961-81-995-013" still resolve to the same
     * canonical "+96181995013" record.
     *
     * Implementation note: the current implementation decrypts every
     * users row in PHP (User::all()) because there is no SQL-side way
     * to express the normalised-digit comparison once any encrypted
     * casts are introduced in future. At the current scale (low
     * thousands of users) this is acceptable; revisit when the table
     * passes ~10k rows.
     *
     * @param  string  $phone  Raw user-typed phone, any formatting.
     */
    public function userByNormalizedPhone(string $phone): ?User;

    /**
     * Strip a phone string to digits only — same logic used for duplicate
     * detection and search matching.
     */
    public function normalizePhone(string $phone): string;
}
