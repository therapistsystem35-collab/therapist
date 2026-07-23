<section
    class="therapist-details__subscription-actions"
    aria-labelledby="therapist-subscription-actions-heading"
>
    <div class="therapist-details__subscription-actions-head">
        <div>
            <h2 id="therapist-subscription-actions-heading" class="therapist-details__section-title">
                Extend subscription
            </h2>
            <p class="therapist-details__subscription-actions-hint">
                Add manual days or send a referral gift without assigning a plan.
            </p>
        </div>
    </div>

    <div class="therapist-details__subscription-actions-grid">
        <article class="therapist-details__subscription-action-card">
            <div class="therapist-details__subscription-action-card-body">
                <h3 class="therapist-details__subscription-action-card-title">Add subscription days</h3>
                <p class="therapist-details__subscription-action-card-hint">
                    Extend access by a custom number of days.
                </p>
            </div>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                x-on:click="manualDaysModalOpen = true"
            >
                <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Add days</span>
            </button>
        </article>

        <article class="therapist-details__subscription-action-card">
            <div class="therapist-details__subscription-action-card-body">
                <h3 class="therapist-details__subscription-action-card-title">Send gift</h3>
                <p class="therapist-details__subscription-action-card-hint">
                    Grant 1 free month for a successful referral.
                </p>
            </div>
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                x-on:click="referralGiftModalOpen = true"
            >
                <x-physio.icon name="gift" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Send gift</span>
            </button>
        </article>
    </div>

    @if ($therapistUserId !== null && $therapistUserId > 0)
        @livewire(
            \App\Filament\Admin\Livewire\TherapistValidityDaysTable::class,
            ['therapistUserId' => $therapistUserId],
            key('therapist-validity-days-table-'.$subscriptionTableVersion)
        )
    @endif
</section>
