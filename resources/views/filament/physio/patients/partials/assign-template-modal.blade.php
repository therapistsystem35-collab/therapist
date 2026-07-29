<x-form-modal
    title="Assign template"
    subtitle="Choose an active template for this {{ $this->templateAssignmentLevel()->value }}."
    dialog-id="assign-template"
    alpine-show="assignTemplateModalOpen"
    wire-reset-method="resetAssignTemplateModal"
    alpine-close-method="assignTemplateModalOpen = false"
>
    <form
        x-on:submit.prevent="
            assignTemplateSubmitting = true;
            $wire.assignSelectedTemplate().finally(() => { assignTemplateSubmitting = false; });
        "
    >
        <fieldset class="tm-form-body" x-bind:disabled="assignTemplateSubmitting">
            <div class="tm-section">
                <div class="tm-field tm-field--full">
                    <label for="assign-template-select" class="tm-label">
                        Template <span class="tm-required">*</span>
                    </label>
                    <select
                        id="assign-template-select"
                        required
                        wire:model="assignPickerTemplateId"
                        class="tm-input"
                    >
                        <option value="">— Select template —</option>
                        @foreach ($this->assignPickerTemplates as $template)
                            <option value="{{ $template->id }}">{{ $template->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </fieldset>

        <div class="tm-form-footer">
            <button
                type="button"
                class="tm-btn tm-btn--ghost"
                x-on:click="assignTemplateModalOpen = false; $wire.resetAssignTemplateModal()"
                x-bind:disabled="assignTemplateSubmitting"
            >
                Cancel
            </button>
            <button type="submit" class="tm-btn tm-btn--primary" x-bind:disabled="assignTemplateSubmitting">
                Assign
            </button>
        </div>
    </form>
</x-form-modal>
