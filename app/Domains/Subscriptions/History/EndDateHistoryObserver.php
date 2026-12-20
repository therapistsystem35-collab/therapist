<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\History;

use App\Domains\Therapists\Models\TherapistProfile;

/** Writes the history row for every end date change, in the same transaction as the change. */
final class EndDateHistoryObserver
{
    public function created(TherapistProfile $profile): void
    {
        if ($profile->subscription_ends_at !== null) {
            $this->record($profile, null);
        }
    }

    public function updated(TherapistProfile $profile): void
    {
        if ($profile->wasChanged('subscription_ends_at')) {
            $this->record($profile, $profile->getRawOriginal('subscription_ends_at'));
        }
    }

    private function record(TherapistProfile $profile, mixed $oldEndsAt): void
    {
        EndDateChange::query()->create([
            'therapist_user_id' => (int) $profile->user_id,
            'old_ends_at' => $oldEndsAt,
            'new_ends_at' => $profile->subscription_ends_at,
            'actor_user_id' => auth()->id(),
            ...EndDateChangeReason::current(),
        ]);
    }
}
