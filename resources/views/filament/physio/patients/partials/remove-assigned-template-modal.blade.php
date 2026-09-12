<x-form-modal
    title="Remove assigned template"
    subtitle="This removes the template from this {{ $this->templateAssignmentContext() }}."
    dialog-id="remove-assigned-template"
    alpine-show="removeAssignedTemplateModalOpen"
    wire-reset-method="resetRemoveAssignedTemplateModal"
    lock-when="removeAssignedTemplateSubmitting"
    teleport
>
    <div class="tm-section">
        <p class="at-modal-lead">
            <strong>{{ $removeAssignedTemplateName ?? 'This template' }}</strong> will no longer appear in the assigned templates list.
        </p>
        <p class="at-modal-copy">
            If answers were already filled, they will no longer be accessible from this {{ $this->templateAssignmentContext() }} after removal.
        </p>
    </div>

    <div class="tm-form-footer">
        <button
            type="button"
            class="tm-btn tm-btn--ghost"
            x-on:click="removeAssignedTemplateModalOpen = false; $wire.resetRemoveAssignedTemplateModal()"
            x-bind:disabled="removeAssignedTemplateSubmitting"
        >
            Cancel
        </button>
        <button
            type="button"
            class="tm-btn tm-btn--danger"
            x-bind:disabled="removeAssignedTemplateSubmitting"
            x-on:click="
                removeAssignedTemplateSubmitting = true;
                $wire.removeAssignedTemplate().finally(() => { removeAssignedTemplateSubmitting = false; });
            "
        >
            <x-loading.busy-button
                alpine-busy="removeAssignedTemplateSubmitting"
                idle-label="Remove template"
                busy-label="Removing…"
            />
        </button>
    </div>
</x-form-modal>
