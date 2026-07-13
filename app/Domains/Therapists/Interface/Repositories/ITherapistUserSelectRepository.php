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
}
