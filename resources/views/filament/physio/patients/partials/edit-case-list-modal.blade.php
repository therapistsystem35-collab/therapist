<x-form-modal
    title="Edit Case"
    subtitle="Update clinical details for this case."
    alpine-show="editCaseModalOpen"
    wire-reset-method="resetEditCaseForm"
    lock-when="editCaseSubmitting"
    dialog-id="edit-patient-case"
    modal-class="tm-modal--case"
>
    <form
        x-on:submit.prevent="
            if (editCaseSubmitting) return;
            if (! $el.reportValidity()) return;
            editCaseSubmitting = true;
            $wire.updateCase().finally(() => { editCaseSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="editCaseSubmitting">
            <div class="tm-section">
                <p class="tm-section__title">Case details</p>
                @include('filament.physio.patients.partials.case-form-fields', [
                    'idPrefix' => 'case-edit',
                    'showStatus' => true,
                ])
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="editCaseSubmitting"
                x-on:click="if (!editCaseSubmitting) { editCaseModalOpen = false; $wire.resetEditCaseForm(); }"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="editCaseSubmitting">
                <x-loading.busy-button alpine-busy="editCaseSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
