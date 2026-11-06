<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Patients;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Presenters\AdminPatientListStatus;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the admin patient directory: the patient user with their first therapist relationship.
 * `id` is the encrypted patient record id (null when the user has no relationship left).
 *
 * @mixin User
 */
final class AdminPatientRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $record = $user->patients->first();
        $therapist = $record?->therapist;
        $profile = $therapist?->therapistProfile;
        $status = AdminPatientListStatus::fromUser($user);
        $name = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        return [
            'id' => $record !== null ? EncryptedId::encode((int) $record->id) : null,
            'name' => $name !== '' ? $name : '—',
            'initials' => $user->initials() !== '' ? $user->initials() : '—',
            'file_no' => $record?->file_no ?? '—',
            'email' => $user->email ?? '—',
            'phone_display' => app(PhoneDisplayFormatter::class)->format($status->contactPhone, '—'),
            'phone_kind' => $status->phoneKind,
            'case_status' => $status->caseStatus,
            'case_variant' => $status->caseVariant,
            'is_active' => (bool) $user->is_active,
            'relationship_count' => $user->patients->count(),
            'therapist' => $therapist === null ? null : [
                'id' => $profile !== null ? EncryptedId::encode((int) $profile->id) : null,
                'name' => trim(($therapist->first_name ?? '').' '.($therapist->last_name ?? '')),
                'type' => $profile?->type?->value,
            ],
        ];
    }
}
