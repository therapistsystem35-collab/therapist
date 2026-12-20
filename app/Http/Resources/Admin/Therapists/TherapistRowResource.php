<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneDisplayFormatter;
use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Support\SubscriptionPlanState;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Therapists\Presenters\AdminTherapistSubscriptionBadge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the admin therapist directory. The profile must have its user loaded.
 *
 * @mixin TherapistProfile
 */
final class TherapistRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TherapistProfile $profile */
        $profile = $this->resource;
        $user = $profile->user;

        return [
            'id' => EncryptedId::encode((int) $profile->id),
            'name' => $user->fullName(),
            'initials' => $user->initials(),
            'type' => $profile->type instanceof \BackedEnum ? $profile->type->value : (string) $profile->type,
            'phone_display' => app(PhoneDisplayFormatter::class)->format($user->phone, ''),
            'email' => (string) ($user->email ?? ''),
            'subscription' => AdminTherapistSubscriptionBadge::for($profile, $user->subscriptions->first()),
            'plan_state' => SubscriptionPlanState::of(
                $profile->subscription_ends_at,
                $user->subscriptions->whereNotNull('plan_id')->sortByDesc('id')->first()?->status === SubscriptionStatus::Cancelled,
            ),
            'is_active' => (bool) $user->is_active,
        ];
    }
}
