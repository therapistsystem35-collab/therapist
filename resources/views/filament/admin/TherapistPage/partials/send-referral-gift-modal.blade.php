<x-form-modal
    title="Send gift"
    subtitle="Grant 1 free month for a successful referral."
    alpine-show="referralGiftModalOpen"
    wire-reset-method="resetReferralGiftForm"
    alpine-close-method="closeReferralGiftModal"
    lock-when="referralGiftSubmitting"
    dialog-id="td-rg"
>
    <form
        id="td-rg-form"
        x-on:submit.prevent="submitReferralGiftForm($el)"
    >
        <fieldset class="tm-form-body" x-bind:disabled="referralGiftSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Referral gift</p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <p class="tm-hint tm-hint--flush">
                            Adds exactly <strong>1 month (30 days)</strong> to this therapist&apos;s current subscription end date.
                        </p>
                    </div>

                    <div class="tm-field tm-field--full" x-data="{ notesCount: 0 }">
                        <label for="td-rg-notes" class="tm-label">Notes</label>
                        <textarea
                            id="td-rg-notes"
                            name="notes"
                            rows="3"
                            maxlength="500"
                            wire:model.blur="referralGiftData.notes"
                            x-init="notesCount = $el.value.length"
                            x-on:input="notesCount = $event.target.value.length"
                            placeholder="Referred friend: name or email"
                            class="tm-input @error('referralGiftData.notes') is-invalid @enderror"
                        ></textarea>
                        @error('referralGiftData.notes')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                        <p class="tm-hint"><span x-text="notesCount">0</span> / 500 characters</p>
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="referralGiftSubmitting"
                x-on:click="if (!referralGiftSubmitting) $dispatch('close-referral-gift-modal')"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="referralGiftSubmitting">
                <x-loading.busy-button
                    alpine-busy="referralGiftSubmitting"
                    idle-label="Send gift"
                    busy-label="Sending…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
