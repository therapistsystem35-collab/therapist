<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Interface\Repositories;

interface ITherapistUserSelectRepository
{
    /**
     * Therapists available for assigning as exercise creater (user_id FK on exercise).
     *
     * @return list<array{user_id: int, label: string}>
     */
    public function allTherapistsForAdminSelectOrderedByLabel(): array;

    /**
     * Active therapist accounts for admin assignment dropdowns.
     *
     * @return list<array{user_id: int, label: string}>
     */
    public function activeTherapistsForAdminSelectOrderedByLabel(): array;

    /**
     * Active therapists for the admin Add Patient assign combobox.
     *
     * @return list<array{
     *     profile_id: int,
     *     name: string,
     *     type: ?string,
     *     email: string,
     *     phone: string
     * }>
     */
    public function activeTherapistsForPatientAssignCombobox(): array;

    /**
     * Resolve `users.id` for a therapist profile primary key (Admin Add Patient).
     */
    public function userIdForProfileId(int $profileId): ?int;

    /**
     * Admin Patients list-filter therapist typeahead suggestions.
     *
     * @return list<array{encrypted_id: string, name: string, type: ?string, profile_id: int}>
     */
    public function suggestTherapistsForAdminFilter(string $term, int $limit = 8): array;
}
