{{--
    Nested under CaseSessionPanel: prefer no body teleport (same as assign modal).
    Parent Alpine should expose `_assignWire` when nested; case page may use $wire.
--}}
@php
    $teleportRemoveAssignedModal = (bool) ($teleportRemoveAssignedModal ?? true);
@endphp
<x-form-modal
    title="Remove assigned template"
    subtitle="This removes the template from this {{ $this->templateAssignmentContext() }}."
    dialog-id="remove-assigned-template"
    alpine-show="removeAssignedTemplateModalOpen"
    alpine-close-method="removeAssignedTemplateModalOpen = false, (_assignWire || $wire).resetRemoveAssignedTemplateModal()"
    lock-when="removeAssignedTemplateSubmitting"
    :teleport="$teleportRemoveAssignedModal"
    overlay-class="{{ $teleportRemoveAssignedModal ? '' : 'tl-modal-overlay' }}"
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
            x-on:click="removeAssignedTemplateModalOpen = false; (_assignWire || $wire).resetRemoveAssignedTemplateModal()"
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
                (_assignWire || $wire).removeAssignedTemplate().finally(() => { removeAssignedTemplateSubmitting = false; });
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
