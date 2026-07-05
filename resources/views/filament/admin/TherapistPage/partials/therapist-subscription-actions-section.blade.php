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
                Add manual days to extend this therapist&apos;s access without assigning a plan.
            </p>
        </div>
        <div class="therapist-details__subscription-actions-buttons">
            <button
                type="button"
                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                x-on:click="manualDaysModalOpen = true"
            >
                <x-physio.icon name="plus" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                <span class="pcd-btn__label">Add days</span>
            </button>
        </div>
    </div>

    @if ($therapistUserId !== null && $therapistUserId > 0)
        @livewire(
            \App\Filament\Admin\Livewire\TherapistValidityDaysTable::class,
            ['therapistUserId' => $therapistUserId],
            key('therapist-validity-days-table-'.$subscriptionTableVersion)
        )
    @endif
</section>
