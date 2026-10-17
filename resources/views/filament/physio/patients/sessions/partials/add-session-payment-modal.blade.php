{{--
    Nested under CaseSessionPanel — Alpine owns amount/date; save goes through
    Livewire.dispatch (no wire:* on the form). Do not Alpine-teleport: nested
    Livewire morph + body teleport flashes wire:id HTML. Page-scope overlay
    comes from .pcd-session-panel-body overflow:visible (no transform containing block).
--}}
<x-form-modal
    title="Add Payment"
    subtitle="Log a session fee for this visit."
    alpine-show="paymentModalOpen"
    alpine-close-method="typeof addPaymentDraftAccidentalClose === 'function' ? addPaymentDraftAccidentalClose(null) : (paymentModalOpen = false)"
    lock-when="paymentSubmitting"
    dialog-id="session-add-payment"
    dirty-key="case.session-payment"
>
    <form x-on:submit.prevent="submitPayment()">
        <x-modal-draft-restored prefix="addPayment" />
        @if ($errors->has('paymentForm.amount'))
            <p class="tm-error tm-error--banner" role="alert">{{ $errors->first('paymentForm.amount') }}</p>
        @endif
        @if ($errors->has('paymentForm.transactionDate'))
            <p class="tm-error tm-error--banner" role="alert">{{ $errors->first('paymentForm.transactionDate') }}</p>
        @endif
        <fieldset
            class="tm-form-body"
            x-bind:disabled="paymentSubmitting"
            x-on:input.debounce.400ms="typeof addPaymentDraftQueueSave === 'function' && addPaymentDraftQueueSave(null)"
            x-on:change="typeof addPaymentDraftQueueSave === 'function' && addPaymentDraftQueueSave(null)"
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
                            class="tm-input @error('paymentForm.amount') is-invalid @enderror"
                            placeholder="0.00"
                            x-model="paymentAmount"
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
                            class="tm-input @error('paymentForm.transactionDate') is-invalid @enderror"
                            x-model="paymentDate"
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
                x-on:click="if (!paymentSubmitting) { typeof addPaymentDraftCancel === 'function' ? addPaymentDraftCancel(null) : (paymentModalOpen = false); }"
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
