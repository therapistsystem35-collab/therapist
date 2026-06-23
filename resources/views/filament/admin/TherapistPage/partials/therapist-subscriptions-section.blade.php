<section
    class="therapist-details__subscriptions"
    aria-labelledby="therapist-subscriptions-heading"
>
    <div class="therapist-details__subscriptions-head">
        <div>
            <h2 id="therapist-subscriptions-heading" class="therapist-details__section-title">
                Subscription history
            </h2>
            <p class="therapist-details__subscriptions-hint">
                View past subscriptions or assign a new plan for this therapist.
            </p>
        </div>
        <div class="therapist-details__subscriptions-actions">
            <button
                type="button"
                class="therapist-details__btn therapist-details__btn--secondary"
                x-on:click="planSubscriptionModalOpen = true"
            >
                Assign plan
            </button>
        </div>
    </div>

    @if ($therapistUserId !== null && $therapistUserId > 0)
        @livewire(
            \App\Filament\Admin\Livewire\TherapistSubscriptionHistoryTable::class,
            ['therapistUserId' => $therapistUserId],
            key('therapist-subscription-table-'.$subscriptionTableVersion)
        )
    @endif
</section>
