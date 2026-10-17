<x-form-modal
    title="Edit Discharge Summary"
    subtitle="Update the discharge summary for this case."
    alpine-show="editCaseDischargeModalOpen"
    wire-reset-method="resetEditCaseDischargeSummary"
    lock-when="editCaseDischargeSubmitting"
    dialog-id="edit-case-discharge"
    dirty-key="case.discharge"
>
    <form
        x-on:submit.prevent="
            if (editCaseDischargeSubmitting) return;
            if (! $el.reportValidity()) return;
            editCaseDischargeSubmitting = true;
            $wire.saveCaseDischargeSummary().finally(() => { editCaseDischargeSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="editCaseDischargeSubmitting">
            <div class="tm-section">
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="edit-case-field-discharge" class="tm-label">Discharge summary</label>
                        <textarea
                            id="edit-case-field-discharge"
                            rows="6"
                            wire:model.blur="caseFieldEdit_discharge_summary"
                            class="tm-input tm-input--textarea @error('caseFieldEdit_discharge_summary') is-invalid @enderror"
                            maxlength="5000"
                            placeholder="Discharge notes, clearance, and follow-up guidance…"
                        ></textarea>
                        @error('caseFieldEdit_discharge_summary')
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
                x-bind:disabled="editCaseDischargeSubmitting"
                x-on:click="editCaseDischargeModalOpen = false; $wire.resetEditCaseDischargeSummary()"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editCaseDischargeSubmitting"
            >
                <x-loading.busy-button alpine-busy="editCaseDischargeSubmitting" idle-label="Save summary" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
