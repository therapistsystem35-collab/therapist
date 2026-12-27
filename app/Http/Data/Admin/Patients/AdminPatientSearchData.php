<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Patients;

use Spatie\LaravelData\Data;

/** POST /api/admin/patients/search: the accounts that match, before one is created. */
final class AdminPatientSearchData extends Data
{
    /**
     * @param  list<AdminPatientSearchHitData>  $results
     */
    public function __construct(
        /** results, toomany or notfound */
        public string $state,
        public array $results,
    ) {}

    /** @param  array{state: string, results: list<array<string, mixed>>}  $result  AdminPatientService::searchUsersForCreate() */
    public static function forResult(array $result): self
    {
        return new self($result['state'], array_map(static fn (array $row): AdminPatientSearchHitData => new AdminPatientSearchHitData(
            id: $row['encrypted_user_id'],
            name: $row['full_name'],
            initials: $row['initials'],
            phone: $row['phone'],
            email: $row['email'],
            dob: $row['dob'],
        ), $result['results']));
    }
}
