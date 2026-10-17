<x-form-modal
    title="Edit Notes"
    subtitle="Update clinical notes for this case."
    alpine-show="editCaseNotesModalOpen"
    wire-reset-method="resetEditCaseNotes"
    lock-when="editCaseNotesSubmitting"
    dialog-id="edit-case-notes"
    dirty-key="case.notes"
>
    <form
        x-on:submit.prevent="
            if (editCaseNotesSubmitting) return;
            if (! $el.reportValidity()) return;
            editCaseNotesSubmitting = true;
            $wire.saveCaseNotes().finally(() => { editCaseNotesSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="editCaseNotesSubmitting">
            <div class="tm-section">
                <div class="tm-grid">
                    <div class="tm-field tm-field--full">
                        <label for="edit-case-field-notes" class="tm-label">Notes</label>
                        <textarea
                            id="edit-case-field-notes"
                            rows="6"
                            wire:model.blur="caseFieldEdit_notes"
                            class="tm-input tm-input--textarea @error('caseFieldEdit_notes') is-invalid @enderror"
                            maxlength="5000"
                            placeholder="Clinical notes for this case…"
                        ></textarea>
                        @error('caseFieldEdit_notes')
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
                x-bind:disabled="editCaseNotesSubmitting"
                x-on:click="editCaseNotesModalOpen = false; $wire.resetEditCaseNotes()"
            >Cancel</button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editCaseNotesSubmitting"
            >
                <x-loading.busy-button alpine-busy="editCaseNotesSubmitting" idle-label="Save notes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
