<x-form-modal
    title="Subscription details"
    subtitle="Full information for this subscription record."
    alpine-show="viewSubscriptionOpen"
    alpine-close-method="closeViewSubscriptionModal"
    dialog-id="plan-subscription-view"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded"
>
    <div class="plan-details-page__view-body" x-show="viewingSubscription" x-cloak>
        <div class="plan-details-page__view-grid">
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Therapist</span>
                <span class="plan-details-page__view-value" x-text="viewingSubscription?.therapist_name ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Email</span>
                <span class="plan-details-page__view-value plan-details-page__view-value--break" x-text="viewingSubscription?.therapist_email ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Plan</span>
                <span class="plan-details-page__view-value" x-text="viewingSubscription?.plan_name ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Total price</span>
                <span class="plan-details-page__view-value" x-text="viewingSubscription?.total_price ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Discount</span>
                <span class="plan-details-page__view-value" x-text="viewingSubscription?.discount ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Start date</span>
                <span class="plan-details-page__view-value" x-text="viewingSubscription?.start_date ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">End date</span>
                <span class="plan-details-page__view-value" x-text="viewingSubscription?.end_date ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Cancelled at</span>
                <span class="plan-details-page__view-value" x-text="viewingSubscription?.cancelled_at ?? '—'"></span>
            </div>
        </div>

        <div class="plan-details-page__view-notes-wrap">
            <span class="plan-details-page__view-label">Notes</span>
            <p class="plan-details-page__view-notes" x-text="viewingSubscription?.notes ?? '—'"></p>
        </div>
    </div>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-on:click="closeViewSubscriptionModal()"
        >
            Close
        </button>
    </div>
</x-form-modal>
