<x-form-modal
    title="Edit admin"
    subtitle="Update this administrator’s name and contact details."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditAdminModal"
    lock-when="adminEditSubmitting"
    dialog-id="edit-admin-modal"
>
    <form wire:ignore.self x-on:submit.prevent="submitEditAdmin($el)">
        <fieldset class="tm-form-body" x-bind:disabled="adminEditSubmitting">
            @include('filament.admin.pages.partials.admin-edit-form-fields-alpine')
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="adminEditSubmitting"
                x-on:click="closeEditAdminModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="adminEditSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="adminEditSubmitting"
                    idle-label="Save changes"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
