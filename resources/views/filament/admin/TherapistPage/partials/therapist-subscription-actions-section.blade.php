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
                class="therapist-details__btn therapist-details__btn--primary"
                x-on:click="manualDaysModalOpen = true"
            >
                Add days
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
