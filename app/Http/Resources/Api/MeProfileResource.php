<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Domains\Appointments\Support\TherapistTimezone;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class MeProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $role = $user->role instanceof UserRole ? $user->role->value : (string) $user->role;

        $data = [
            'id' => (int) $user->id,
            'first_name' => (string) ($user->first_name ?? ''),
            'middle_name' => $user->middle_name !== null && $user->middle_name !== ''
                ? (string) $user->middle_name
                : null,
            'last_name' => (string) ($user->last_name ?? ''),
            'email' => (string) ($user->email ?? ''),
            'phone' => (string) ($user->phone ?? ''),
            'gender' => $user->gender !== null ? (string) $user->gender : null,
            'role' => $role,
            'name' => $user->fullName(),
        ];

        if ($user->isPhysioTherapist()) {
            $profile = $user->therapistProfile;
            $data['practice'] = $profile === null ? null : [
                'timezone' => TherapistTimezone::current($profile),
                'currency' => (string) ($profile->currency ?? 'USD'),
                'lbp_rate' => (float) ($profile->lbp_rate ?? 1),
            ];
        }

        return $data;
    }
}
