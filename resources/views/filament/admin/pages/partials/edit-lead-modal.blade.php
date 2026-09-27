<x-form-modal
    title="Edit lead"
    subtitle="Update contact details, status, and follow-up information."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditLeadModal"
    lock-when="leadEditSubmitting"
    dialog-id="edit-lead-modal"
>
    <form wire:ignore.self x-on:submit.prevent="submitEditLead($el)">
        <fieldset class="tm-form-body" x-bind:disabled="leadEditSubmitting">
            @include('filament.admin.pages.partials.lead-edit-form-fields-alpine')
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="leadEditSubmitting"
                x-on:click="closeEditLeadModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="leadEditSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="leadEditSubmitting"
                    idle-label="Save changes"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
