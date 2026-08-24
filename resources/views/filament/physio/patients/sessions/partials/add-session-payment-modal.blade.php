<x-form-modal
    title="Add Payment"
    subtitle="Log a session fee for this visit."
    alpine-show="paymentModalOpen"
    alpine-close-method="addPaymentDraftAccidentalClose($wire)"
    lock-when="paymentSubmitting"
    dialog-id="session-add-payment"
    teleport-to-body="true"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (paymentSubmitting) return;
            if (! $el.reportValidity()) return;
            paymentSubmitting = true;
            $wire.saveSessionPayment().finally(() => { paymentSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="addPayment" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="paymentSubmitting"
            x-on:input.debounce.400ms="addPaymentDraftQueueSave($wire)"
            x-on:change="addPaymentDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Payment details</p>

                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="session-payment-amount" class="tm-label">
                            Amount ({{ $this->therapistCurrencySymbol() }}) <span class="tm-required">*</span>
                        </label>
                        <input
                            id="session-payment-amount"
                            type="number"
                            step="0.01"
                            min="0.01"
                            required
                            wire:model.blur="paymentForm.amount"
                            class="tm-input @error('paymentForm.amount') is-invalid @enderror"
                            placeholder="0.00"
                        />
                        @error('paymentForm.amount')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="session-payment-date" class="tm-label">
                            Date <span class="tm-required">*</span>
                        </label>
                        <input
                            id="session-payment-date"
                            type="date"
                            required
                            wire:model.blur="paymentForm.transactionDate"
                            class="tm-input @error('paymentForm.transactionDate') is-invalid @enderror"
                        />
                        @error('paymentForm.transactionDate')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <span class="tm-label">Category</span>
                        <span class="psd-payment-category-badge" aria-label="Category: Session Fees">Session Fees</span>
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="paymentSubmitting"
                x-on:click="if (!paymentSubmitting) addPaymentDraftCancel($wire)"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="paymentSubmitting"
            >
                <x-loading.busy-button alpine-busy="paymentSubmitting" idle-label="Save Payment" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
