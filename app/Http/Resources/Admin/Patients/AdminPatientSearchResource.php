<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Patients;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The add-patient search (AdminPatientService::searchUsersForCreate): `results` or `notfound`, people by encrypted user id.
 */
final class AdminPatientSearchResource extends JsonResource
{
    /**
     * @return array{state: string, results: list<array<string, mixed>>}
     */
    public function toArray(Request $request): array
    {
        /** @var array{state: string, results: list<array<string, mixed>>} $result */
        $result = $this->resource;

        return [
            'state' => $result['state'],
            'results' => array_map(static fn (array $row): array => [
                'id' => $row['encrypted_user_id'],
                'name' => $row['full_name'],
                'initials' => $row['initials'],
                'phone' => $row['phone'],
                'email' => $row['email'],
                'dob' => $row['dob'],
            ], $result['results']),
        ];
    }
}
