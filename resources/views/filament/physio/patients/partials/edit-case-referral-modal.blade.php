<x-form-modal
    title="Edit Referral"
    subtitle="Referral and reason for referral apply to this patient across all cases."
    alpine-show="editCaseReferralModalOpen"
    alpine-close-method="editReferralDraftAccidentalClose($wire)"
    lock-when="editCaseReferralSubmitting"
    dialog-id="edit-case-referral"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (editCaseReferralSubmitting) return;
            if (! $el.reportValidity()) return;
            editCaseReferralSubmitting = true;
            $wire.saveCaseReferral().finally(() => { editCaseReferralSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="editReferral" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editCaseReferralSubmitting"
            x-on:input.debounce.400ms="editReferralDraftQueueSave($wire)"
            x-on:change="editReferralDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Reason for Referral</p>

                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="edit-case-referred-by" class="tm-label">Referred by Dr.</label>
                        <input
                            id="edit-case-referred-by"
                            type="text"
                            wire:model.blur="caseReferralEdit_reffered_by"
                            class="tm-input @error('caseReferralEdit_reffered_by') is-invalid @enderror"
                            maxlength="255"
                            x-name-capitalize
                        />
                        @error('caseReferralEdit_reffered_by')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="edit-case-referred-date" class="tm-label">Date of referral</label>
                        <input
                            id="edit-case-referred-date"
                            type="date"
                            wire:model.blur="caseReferralEdit_referred_date"
                            class="tm-input @error('caseReferralEdit_referred_date') is-invalid @enderror"
                            max="{{ now()->toDateString() }}"
                        />
                        @error('caseReferralEdit_referred_date')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-referral-diagnosis" class="tm-label">Referral Diagnosis</label>
                        <textarea
                            id="edit-case-referral-diagnosis"
                            rows="3"
                            wire:model.blur="caseReferralEdit_diagnosis"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_diagnosis') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_diagnosis')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-chief-complaint" class="tm-label">Chief Complaint</label>
                        <textarea
                            id="edit-case-chief-complaint"
                            rows="3"
                            wire:model.blur="caseReferralEdit_note"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_note') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_note')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-pmh" class="tm-label">Past Medical History</label>
                        <textarea
                            id="edit-case-pmh"
                            rows="3"
                            wire:model.blur="caseReferralEdit_pmh"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_pmh') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_pmh')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-family-history" class="tm-label">FH — Family history</label>
                        <textarea
                            id="edit-case-family-history"
                            rows="3"
                            wire:model.blur="caseReferralEdit_family_history"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_family_history') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_family_history')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-ghs" class="tm-label">General Health Status</label>
                        <textarea
                            id="edit-case-ghs"
                            rows="3"
                            wire:model.blur="caseReferralEdit_general_health_status"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_general_health_status') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_general_health_status')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-referral-medication" class="tm-label">Medication</label>
                        <textarea
                            id="edit-case-referral-medication"
                            rows="3"
                            wire:model.blur="caseReferralEdit_referral_medication"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_referral_medication') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_referral_medication')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="editCaseReferralSubmitting"
                x-on:click="if (!editCaseReferralSubmitting) editReferralDraftCancel($wire)"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editCaseReferralSubmitting"
            >
                <x-loading.busy-button alpine-busy="editCaseReferralSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
