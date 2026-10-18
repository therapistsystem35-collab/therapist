<x-form-modal
    title="Edit Referral"
    subtitle="Referral and reason for referral apply to this patient across all cases."
    alpine-show="editCaseReferralModalOpen"
    alpine-close-method="editReferralDraftAccidentalClose($wire)"
    lock-when="editCaseReferralSubmitting"
    dialog-id="edit-case-referral"
    dirty-key="case.referral"
>
    <form
        wire:ignore
        data-case-referral-form
        x-on:submit.prevent="
            if (editCaseReferralSubmitting) return;
            if (typeof window.theralinkSyncFormFieldsToWire === 'function') {
                window.theralinkSyncFormFieldsToWire($wire, $el, window.caseReferralFormSyncMap);
            }
            if (! $el.reportValidity()) return;
            editCaseReferralSubmitting = true;
            $wire.saveCaseReferral()
                .then(() => {
                    editCaseReferralModalOpen = false;
                    if (typeof editReferralDraftHandleSaved === 'function') {
                        editReferralDraftHandleSaved($wire);
                    }
                })
                .finally(() => { editCaseReferralSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="editReferral" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editCaseReferralSubmitting"
            x-on:input.debounce.400ms="
                if (typeof window.theralinkSyncFormFieldsToWire === 'function') {
                    window.theralinkSyncFormFieldsToWire($wire, $el.closest('form'), window.caseReferralFormSyncMap);
                }
                editReferralDraftQueueSave($wire);
            "
            x-on:change="
                if (typeof window.theralinkSyncFormFieldsToWire === 'function') {
                    window.theralinkSyncFormFieldsToWire($wire, $el.closest('form'), window.caseReferralFormSyncMap);
                }
                editReferralDraftQueueSave($wire);
            "
        >
            <div class="tm-section">
                <p class="tm-section__title">Reason for Referral</p>

                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="edit-case-referred-by" class="tm-label">Referred by Dr.</label>
                        <input
                            id="edit-case-referred-by"
                            type="text"
                            class="tm-input"
                            maxlength="255"
                            x-name-capitalize
                        />
                    </div>

                    <div class="tm-field">
                        <label for="edit-case-referred-date" class="tm-label">Date of referral</label>
                        <input
                            id="edit-case-referred-date"
                            type="date"
                            class="tm-input"
                            max="{{ now()->toDateString() }}"
                        />
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-referral-diagnosis" class="tm-label">Referral Diagnosis</label>
                        <textarea
                            id="edit-case-referral-diagnosis"
                            rows="3"
                            class="tm-input tm-input--textarea"
                            maxlength="5000"
                        ></textarea>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-chief-complaint" class="tm-label">Chief Complaint</label>
                        <textarea
                            id="edit-case-chief-complaint"
                            rows="3"
                            class="tm-input tm-input--textarea"
                            maxlength="5000"
                        ></textarea>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-pmh" class="tm-label">Past Medical History</label>
                        <textarea
                            id="edit-case-pmh"
                            rows="3"
                            class="tm-input tm-input--textarea"
                            maxlength="5000"
                        ></textarea>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-family-history" class="tm-label">FH — Family History</label>
                        <textarea
                            id="edit-case-family-history"
                            rows="3"
                            class="tm-input tm-input--textarea"
                            maxlength="5000"
                        ></textarea>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-ghs" class="tm-label">General Health Status</label>
                        <textarea
                            id="edit-case-ghs"
                            rows="3"
                            class="tm-input tm-input--textarea"
                            maxlength="5000"
                        ></textarea>
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-referral-medication" class="tm-label">Medication</label>
                        <textarea
                            id="edit-case-referral-medication"
                            rows="3"
                            class="tm-input tm-input--textarea"
                            maxlength="5000"
                        ></textarea>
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
