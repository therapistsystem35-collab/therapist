<x-form-modal
    title="Add Payment"
    subtitle="Log a session fee for this visit."
    alpine-show="paymentModalOpen"
    alpine-close-method="addPaymentDraftAccidentalClose($wire)"
    lock-when="paymentSubmitting"
    dialog-id="session-add-payment"
    teleport
>
    <form
        x-on:submit.prevent="
            if (paymentSubmitting) return;
            if (typeof window.theralinkSyncFormFieldsToWire === 'function') {
                window.theralinkSyncFormFieldsToWire($wire, $el, {
                    '#session-payment-amount': 'paymentForm.amount',
                    '#session-payment-date': 'paymentForm.transactionDate',
                });
            }
            if (! $el.reportValidity()) return;
            paymentSubmitting = true;
            $wire.saveSessionPayment().finally(() => { paymentSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="addPayment" />
        @if ($errors->has('paymentForm.amount'))
            <p class="tm-error tm-error--banner" role="alert">{{ $errors->first('paymentForm.amount') }}</p>
        @endif
        @if ($errors->has('paymentForm.transactionDate'))
            <p class="tm-error tm-error--banner" role="alert">{{ $errors->first('paymentForm.transactionDate') }}</p>
        @endif
        <fieldset
            wire:ignore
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
                            Amount ({{ $this->sessionPaymentCurrencySymbol() }}) <span class="tm-required">*</span>
                        </label>
                        <input
                            id="session-payment-amount"
                            type="number"
                            step="{{ $this->paymentAmountInputStep() }}"
                            min="{{ $this->minimumPaymentDisplayAmount() }}"
                            required
                            wire:model.blur="paymentForm.amount"
                            class="tm-input @error('paymentForm.amount') is-invalid @enderror"
                            placeholder="0.00"
                        />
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
                <x-loading.busy-button alpine-busy="paymentSubmitting" idle-label="Save payment" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
