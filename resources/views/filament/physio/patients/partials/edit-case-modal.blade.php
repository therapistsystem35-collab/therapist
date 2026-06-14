<x-form-modal
    title="Edit case"
    subtitle="Update case details shown in the cases list."
    alpine-show="editCaseModalOpen"
    wire-reset-method="resetEditCaseForm"
    lock-when="editCaseSubmitting"
    dialog-id="edit-patient-case"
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
                <p class="text-xs text-gray-500 mt-3" style="font-size:12px;color:#6b7280;margin-top:12px;">
                    Assessment status is updated from the case physical assessment workflow, not here.
                </p>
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
                <span x-show="! editCaseSubmitting">Save changes</span>
                <span x-show="editCaseSubmitting" x-cloak>Saving…</span>
            </button>
        </div>
    </form>
</x-form-modal>
