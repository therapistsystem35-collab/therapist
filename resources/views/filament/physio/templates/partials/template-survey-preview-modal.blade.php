<x-form-modal
    title="Preview template"
    subtitle="Fill the form as a patient would. Complete checks answers with the same rules as a real save — nothing is stored."
    alpine-show="previewModalOpen"
    alpine-close-method="closePreviewModal"
    lock-when="previewFillSubmitting"
    wire-reset-method="resetPreviewFill"
    dialog-id="template-survey-preview-modal"
    modal-class="tpl-survey-preview-modal"
    teleport
>
    <div class="tm-form-body tpl-survey-preview">
        <fieldset class="tm-form-body tpl-survey-preview-fields" x-bind:disabled="previewFillSubmitting">
            <div
                id="template-survey-preview-host"
                class="tpl-survey-preview-host"
                wire:ignore
            ></div>
        </fieldset>
        <div class="tm-footer">
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-bind:disabled="previewFillSubmitting"
                x-on:click="closePreviewModal()"
            >
                Close
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--primary"
                x-bind:disabled="previewFillSubmitting"
                x-on:click="submitPreviewFill()"
            >
                <x-loading.busy-button
                    alpine-busy="previewFillSubmitting"
                    idle-label="Complete"
                    busy-label="Checking…"
                />
            </button>
        </div>
    </div>
</x-form-modal>
