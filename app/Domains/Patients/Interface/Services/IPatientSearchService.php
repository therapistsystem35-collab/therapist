<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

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
}
