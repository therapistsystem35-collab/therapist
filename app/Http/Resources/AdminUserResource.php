<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One administrator row for GET/POST/PUT /api/admin/admins.
 * The public id is an EncryptedId. The numeric primary key stays on the server.
 *
 * @mixin User
 */
final class AdminUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $user->id),
            'first_name' => (string) $user->first_name,
            'middle_name' => (string) ($user->middle_name ?? ''),
            'last_name' => (string) $user->last_name,
            'name' => $user->fullName(),
            'initials' => $user->initials(),
            'email' => (string) $user->email,
            'phone' => (string) ($user->phone ?? ''),
            'phone_display' => app(PhoneDisplayFormatter::class)->format($user->phone),
            'created_at' => $user->created_at?->toFormattedDateString(),
        ];
    }
}
