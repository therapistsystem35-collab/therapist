<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Admin;

use App\Core\Support\EncryptedId;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin TherapistProfile
 */
final class AdminTherapistListItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TherapistProfile $profile */
        $profile = $this->resource;
        $user = $profile->user;
        $subscription = $user?->subscriptions?->first();
        $endsAt = $profile->subscription_ends_at;
        $subscriptionActive = $endsAt === null || $endsAt->isFuture();

        return [
            'id' => EncryptedId::encode((int) $profile->id),
            'name' => $user?->fullName() ?? '—',
            'email' => $user?->email,
            'phone' => $user?->phone,
            'type' => $profile->type?->value,
            'is_active' => (bool) ($user?->is_active ?? false),
            'plan_name' => $subscription?->plan?->name,
            'subscription_active' => $subscriptionActive,
            'subscription_ends_at' => $endsAt?->toIso8601String(),
        ];
    }
}
