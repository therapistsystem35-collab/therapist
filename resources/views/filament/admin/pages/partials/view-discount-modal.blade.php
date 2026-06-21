<x-form-modal
    title="Discount details"
    subtitle="Full information for this discount offer."
    alpine-show="viewDiscountOpen"
    alpine-close-method="closeViewDiscountModal"
    dialog-id="plan-discount-view"
    overlay-class="tm-overlay--bounded"
    modal-class="tm-modal--bounded"
>
    <div class="plan-details-page__view-body" x-show="viewingDiscount" x-cloak>
        <div class="plan-details-page__view-grid">
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Type</span>
                <span class="plan-details-page__view-value" x-text="viewingDiscount?.type_label ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Value</span>
                <span class="plan-details-page__view-value" x-text="viewingDiscount?.value ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Status</span>
                <span class="plan-details-page__view-value" x-text="viewingDiscount?.status_label ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Expiry date</span>
                <span class="plan-details-page__view-value" x-text="viewingDiscount?.expiry_date ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field plan-details-page__view-field--full">
                <span class="plan-details-page__view-label">Billing periods</span>
                <span class="plan-details-page__view-value" x-text="viewingDiscount?.billing_periods ?? '—'"></span>
            </div>
            <div class="plan-details-page__view-field">
                <span class="plan-details-page__view-label">Created</span>
                <span class="plan-details-page__view-value" x-text="viewingDiscount?.created_at ?? '—'"></span>
            </div>
        </div>
    </div>

    <div class="tm-footer">
        <button
            type="button"
            class="tm-btn tm-btn--primary"
            x-on:click="closeViewDiscountModal()"
        >
            Close
        </button>
    </div>
</x-form-modal>
