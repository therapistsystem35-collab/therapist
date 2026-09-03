<x-form-modal
    title="Edit payment amount"
    subtitle="Correct the recorded charge. This does not refund or re-charge."
    alpine-show="editAmountModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditAmountModal"
    lock-when="amountEditSubmitting"
    dialog-id="edit-payment-amount"
    modal-class="billing-amount-modal"
>
    <form
        id="admin-payment-amount-edit-form"
        wire:ignore.self
        x-on:submit.prevent="submitEditAmount($el)"
    >
        <fieldset class="tm-form-body" x-bind:disabled="amountEditSubmitting">
            <div class="tm-section">
                <dl class="billing-amount-modal__context" aria-label="Payment details">
                    <div class="billing-amount-modal__context-item">
                        <dt class="billing-amount-modal__k">Therapist</dt>
                        <dd class="billing-amount-modal__v" x-text="editAmountDraft.therapist_name || '—'"></dd>
                    </div>
                    <div class="billing-amount-modal__context-item">
                        <dt class="billing-amount-modal__k">Plan</dt>
                        <dd class="billing-amount-modal__v" x-text="editAmountDraft.plan_name || '—'"></dd>
                    </div>
                    <div class="billing-amount-modal__context-item billing-amount-modal__context-item--full">
                        <dt class="billing-amount-modal__k">Invoice</dt>
                        <dd class="billing-amount-modal__v" x-text="editAmountDraft.invoice_number || '—'"></dd>
                    </div>
                </dl>

                <div class="tm-field tm-field--full">
                    <label class="tm-label" id="admin-payment-edit-amount-label" for="admin-payment-edit-amount">
                        Amount
                        <span class="tm-required">*</span>
                    </label>
                    <div
                        class="billing-amount-modal__money"
                        role="group"
                        aria-labelledby="admin-payment-edit-amount-label"
                    >
                        <span class="billing-amount-modal__money-prefix" aria-hidden="true">$</span>
                        <input
                            id="admin-payment-edit-amount"
                            type="text"
                            inputmode="decimal"
                            class="billing-amount-modal__money-input"
                            autocomplete="off"
                            spellcheck="false"
                            required
                            placeholder="0.00"
                            pattern="^\d{1,8}(\.\d{1,2})?$"
                            title="Enter a non-negative amount with up to two decimal places"
                            x-model="editAmountDraft.amount"
                        >
                        <span
                            class="billing-amount-modal__money-suffix"
                            x-text="editAmountDraft.currency || 'USD'"
                        ></span>
                    </div>
                    <p class="billing-amount-modal__hint">Updates the recorded payment only — not the therapist’s plan or access.</p>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="amountEditSubmitting"
                x-on:click="closeEditAmountModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="amountEditSubmitting"
            >
                <x-loading.busy-button alpine-busy="amountEditSubmitting" idle-label="Save amount" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
