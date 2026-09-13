{{--
    Session assigned templates island (H6 Phase 7).
    Owns assign / remove / fill Alpine + Concern state; case context stays on PatientCaseDetail.
--}}
@php
    $case = $this->case;
    $sessionId = (int) $this->sessionId;
@endphp

@if ($case !== null)
<div
    class="psd-session-templates-island"
    wire:key="session-assigned-templates-{{ $sessionId }}"
    x-data="window.physioSessionAssignedTemplatesPage
        ? physioSessionAssignedTemplatesPage(@js($sessionId))
        : {
            assignTemplateModalOpen: false,
            assignTemplateSubmitting: false,
            removeAssignedTemplateModalOpen: false,
            removeAssignedTemplateSubmitting: false,
            openAssignTemplateModal() {
                this.assignTemplateSubmitting = false;
                this.assignTemplateModalOpen = true;
                this.$wire.openAssignTemplateModal();
            },
        }"
    x-on:close-assign-template-modal.window="assignTemplateModalOpen = false; typeof assignTemplateDraftHandleSaved === 'function' && assignTemplateDraftHandleSaved($wire)"
    x-on:open-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'session') removeAssignedTemplateModalOpen = true"
    x-on:close-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'session') { removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false }"
    x-on:open-fill-template-modal.window="if (($event.detail.context ?? null) === 'session') { $nextTick(() => { $store.fillTemplateModal.openFor('session') }) }"
    x-on:close-fill-template-modal.window="if (($event.detail.context ?? null) === 'session') { $store.fillTemplateModal.closeFor('session') }"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('session-templates-{{ $sessionId }}', (assignTemplateModalOpen || removeAssignedTemplateModalOpen || ($store.fillTemplateModal && $store.fillTemplateModal.isOpenFor('session'))))"
>
@include('filament.physio.patients.partials.fill-template-modal-store')

@script
<script>
(() => {
    const sessionId = @js($sessionId);

    window.physioSessionAssignedTemplatesPage = (boundSessionId = sessionId) => ({
        assignTemplateModalOpen: false,
        assignTemplateSubmitting: false,
        removeAssignedTemplateModalOpen: false,
        removeAssignedTemplateSubmitting: false,
        init() {
            Object.assign(this, window.theralinkModalDraftMixin({
                prefix: 'assignTemplate',
                key: `modal-assign-template:session:${boundSessionId}`,
                fields: ['assignPickerTemplateId'],
                alpineShow: 'assignTemplateModalOpen',
                wireResetMethod: 'resetAssignTemplateModal',
                isSubmitting: (c) => c.assignTemplateSubmitting,
            }));
        },
        openAssignTemplateModal() {
            this.assignTemplateSubmitting = false;
            this.assignTemplateModalOpen = true;
            this.assignTemplateDraftPrepareOpen($wire, async (hasDraft) => {
                if (! hasDraft) {
                    await $wire.openAssignTemplateModal();
                }
            });
        },
    });
})();
</script>
@endscript

  @include('filament.physio.patients.partials.assigned-templates-section', [
      'sectionThemeClass' => 'psd-templates-card',
      'anchorId' => 'session-assigned-templates',
      'scrollEvent' => 'scroll-to-session-templates',
      'case' => $case,
  ])

  @if ($fillingEntryId)
    @include('filament.physio.patients.partials.fill-template-modal', ['case' => $case])
  @endif
</div>
@endif
