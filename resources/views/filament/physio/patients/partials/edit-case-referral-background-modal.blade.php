<x-form-modal
    title="Edit Referral & Background"
    subtitle="Update case-specific referral context and activity limits."
    alpine-show="editCaseReferralBackgroundModalOpen"
    alpine-close-method="editReferralDraftAccidentalClose($wire)"
    lock-when="editCaseReferralBackgroundSubmitting"
    dialog-id="edit-case-referral-background"
    dirty-key="case.referral-background"
>
    <form
        wire:ignore
        x-on:submit.prevent="
            if (editCaseReferralBackgroundSubmitting) return;
            if (! $el.reportValidity()) return;
            editCaseReferralBackgroundSubmitting = true;
            $wire.saveCaseReferralBackground().finally(() => { editCaseReferralBackgroundSubmitting = false; });
        "
    >
        <x-modal-draft-restored prefix="editReferral" />
        <fieldset
            class="tm-form-body"
            x-bind:disabled="editCaseReferralBackgroundSubmitting"
            x-on:input.debounce.400ms="editReferralDraftQueueSave($wire)"
            x-on:change="editReferralDraftQueueSave($wire)"
        >
            <div class="tm-section">
                <p class="tm-section__title">Referral</p>

                <div class="tm-grid">
                    <div class="tm-field">
                        <label for="edit-case-referred-by-dr" class="tm-label">Referred by Dr.</label>
                        <input
                            id="edit-case-referred-by-dr"
                            type="text"
                            wire:model.blur="caseReferralEdit_referred_by_dr"
                            class="tm-input @error('caseReferralEdit_referred_by_dr') is-invalid @enderror"
                            maxlength="255"
                            x-name-capitalize
                        />
                        @error('caseReferralEdit_referred_by_dr')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field">
                        <label for="edit-case-date-of-referral" class="tm-label">Date of referral</label>
                        <input
                            id="edit-case-date-of-referral"
                            type="date"
                            wire:model.blur="caseReferralEdit_date_of_referral"
                            class="tm-input @error('caseReferralEdit_date_of_referral') is-invalid @enderror"
                            max="{{ now()->toDateString() }}"
                        />
                        @error('caseReferralEdit_date_of_referral')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="tm-section">
                <p class="tm-section__title">Reason for referral</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="edit-case-chief-complaint" class="tm-label">Chief Complaint</label>
                        <textarea
                            id="edit-case-chief-complaint"
                            rows="3"
                            wire:model.blur="caseReferralEdit_chief_complaint"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_chief_complaint') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_chief_complaint')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-pmh" class="tm-label">Past Medical History</label>
                        <textarea
                            id="edit-case-pmh"
                            rows="3"
                            wire:model.blur="caseReferralEdit_past_medical_history"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_past_medical_history') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_past_medical_history')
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
                </div>
            </div>

            <div class="tm-section">
                <p class="tm-section__title">Activities</p>

                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="edit-case-activities-personal" class="tm-label">Personal Activities</label>
                        <textarea
                            id="edit-case-activities-personal"
                            rows="3"
                            wire:model.blur="caseReferralEdit_activities_personal"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_activities_personal') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_activities_personal')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-activities-work" class="tm-label">Occupational / Work Activities</label>
                        <textarea
                            id="edit-case-activities-work"
                            rows="3"
                            wire:model.blur="caseReferralEdit_activities_work"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_activities_work') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_activities_work')
                            <span class="tm-error">{{ $message }}</span>
                        @enderror
                    </div>

                    <div class="tm-field tm-field--full">
                        <label for="edit-case-activities-devices" class="tm-label">Assistive / Adaptive Devices</label>
                        <textarea
                            id="edit-case-activities-devices"
                            rows="3"
                            wire:model.blur="caseReferralEdit_activities_devices"
                            class="tm-input tm-input--textarea @error('caseReferralEdit_activities_devices') is-invalid @enderror"
                            maxlength="5000"
                        ></textarea>
                        @error('caseReferralEdit_activities_devices')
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
                x-bind:disabled="editCaseReferralBackgroundSubmitting"
                x-on:click="if (!editCaseReferralBackgroundSubmitting) editReferralDraftCancel($wire)"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editCaseReferralBackgroundSubmitting"
            >
                <x-loading.busy-button alpine-busy="editCaseReferralBackgroundSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
