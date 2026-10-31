<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
final class AuthUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'id' => (int) $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'name' => $user->fullName(),
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->role?->value,
            'is_active' => (bool) $user->is_active,
        ];
    }
}
