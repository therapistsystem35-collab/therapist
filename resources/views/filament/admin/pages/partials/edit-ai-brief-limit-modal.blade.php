<x-form-modal
    title="Update request limit"
    subtitle="The new limit cannot be below requests already used."
    alpine-show="editModalOpen"
    wire-reset-method="resetEditForm"
    alpine-close-method="closeEditModal"
    lock-when="editSubmitting"
    dialog-id="edit-ai-brief-limit-modal"
    teleport
>
    <form x-on:submit.prevent="submitEdit($el)">
        <fieldset class="tm-form-body" x-bind:disabled="editSubmitting">
            <section class="tm-section">
                <h3 class="tm-section__title">Limit</h3>
                <p class="tm-hint" x-text="editDraft.therapistName"></p>
                <div class="tm-grid">
                    <div class="tm-field tm-field--full" wire:ignore>
                        <label for="ebl-limit" class="tm-label">
                            Request limit <span class="tm-required">*</span>
                        </label>
                        <input
                            id="ebl-limit"
                            type="number"
                            inputmode="numeric"
                            x-bind:min="editDraft.minLimit"
                            max="{{ $maxLimit }}"
                            step="1"
                            class="tm-input"
                            x-model="editDraft.requestLimit"
                            required
                        >
                        <p class="tm-hint" x-text="'Cannot be below the ' + editDraft.minLimit + ' requests already used.'"></p>
                    </div>
                    <x-form-field-error field="requestLimit" wire-key="editData.requestLimit" />
                </div>
            </section>
        </fieldset>

        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="editSubmitting"
                x-on:click="closeEditModal()"
            >
                Cancel
            </button>
            <button
                type="submit"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="editSubmitting"
            >
                <x-loading.busy-button
                    alpine-busy="editSubmitting"
                    idle-label="Save changes"
                    busy-label="Saving…"
                />
            </button>
        </div>
    </form>
</x-form-modal>
