<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Patients;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One therapist suggestion of the admin patients filter and the add-patient form
 * (TherapistUserSelectRepository::suggestTherapistsForAdminFilter or activeTherapistsForPatientAssignCombobox row); `id` is the encrypted profile id.
 */
final class AdminPatientTherapistOptionResource extends JsonResource
{
    /**
     * @return array{id: string, name: string, type: string|null, email: string|null, phone: string|null}
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $row */
        $row = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $row['profile_id']),
            'name' => (string) $row['name'],
            'type' => isset($row['type']) ? (string) $row['type'] : null,
            // Only the full active list (the add-patient combobox) carries these; the browser filters on them.
            'email' => isset($row['email']) && $row['email'] !== '' ? (string) $row['email'] : null,
            'phone' => isset($row['phone']) && $row['phone'] !== '' ? (string) $row['phone'] : null,
        ];
    }
}
