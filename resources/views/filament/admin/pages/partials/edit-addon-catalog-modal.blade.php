<x-form-modal
    title="Edit add-on"
    subtitle="Update monthly pricing and availability."
    alpine-show="addonEditModalOpen"
    wire-reset-method="resetEditAddonForm"
    alpine-close-method="closeEditAddonModal"
    lock-when="addonEditSubmitting"
    dialog-id="edit-addon-catalog"
>
    <form
        id="addon-catalog-edit-form"
        wire:ignore.self
        x-on:submit.prevent="submitEditAddon($el)"
    >
        <fieldset class="tm-form-body" x-bind:disabled="addonEditSubmitting">
            <div class="tm-field">
                <label class="tm-label" for="addon-edit-name">Add-on</label>
                <input
                    id="addon-edit-name"
                    type="text"
                    class="tm-input"
                    x-bind:value="editAddonDraft.name"
                    readonly
                    disabled
                >
            </div>

            <div class="tm-field">
                <label class="tm-label" for="addon-edit-price">Monthly price (USD)</label>
                <input
                    id="addon-edit-price"
                    type="number"
                    step="0.01"
                    min="0"
                    class="tm-input"
                    x-model="editAddonDraft.price"
                    required
                >
            </div>

            <div class="tm-field tm-field--checkbox">
                <label class="tm-checkbox">
                    <input type="checkbox" x-model="editAddonDraft.is_active">
                    <span>Active (available for purchase)</span>
                </label>
            </div>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="addonEditSubmitting"
                x-on:click="closeEditAddonModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="addonEditSubmitting"
            >
                <x-loading.busy-button alpine-busy="addonEditSubmitting" idle-label="Save changes" busy-label="Saving…" />
            </button>
        </div>
    </form>
</x-form-modal>
