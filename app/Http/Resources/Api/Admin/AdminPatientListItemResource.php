<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class AdminPatientListItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $firstPatient = $user->patients->first();
        $therapistUser = $firstPatient?->therapist;

        return [
            'id' => $firstPatient !== null
                ? EncryptedId::encode((int) $firstPatient->id)
                : null,
            'name' => $user->fullName(),
            'file_no' => $firstPatient?->file_no,
            'email' => $user->email,
            'phone' => $user->phone,
            'is_active' => (bool) $user->is_active,
            'has_open_case' => (bool) ($user->has_open_case ?? false),
            'therapist_name' => $therapistUser?->fullName(),
            'relationship_count' => $user->patients->count(),
        ];
    }
}
