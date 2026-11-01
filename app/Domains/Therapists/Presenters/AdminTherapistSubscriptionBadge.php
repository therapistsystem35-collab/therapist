<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Presenters;

use App\Domains\Therapists\Models\TherapistProfile;

/**
 * Subscription pill for one admin therapist-list row.
 * The Blade table and the JSON index both read this.
 */
final class AdminTherapistSubscriptionBadge
{
    /**
     * @return array{label: string, variant: string}
     */
    public static function for(TherapistProfile $profile, mixed $subscription): array
    {
        if ($subscription === null) {
            return ['label' => 'None', 'variant' => 'neutral'];
        }

        $active = $profile->subscription_ends_at === null || $profile->subscription_ends_at->isFuture();
        $planName = $subscription->plan?->name ?? null;
        $label = filled($planName)
            ? ucfirst((string) $planName)
            : ($active ? 'Active' : 'Expired');

        return [
            'label' => $label,
            'variant' => $active ? 'success' : 'danger',
        ];
    }
}
