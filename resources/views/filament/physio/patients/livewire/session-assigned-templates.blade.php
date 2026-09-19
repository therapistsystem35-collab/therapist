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
            _assignWire: null,
            init() {
                const wireId = this.$el?.getAttribute?.('wire:id');
                this._assignWire = wireId && window.Livewire
                    ? window.Livewire.find(wireId)
                    : this.$wire;
            },
            openAssignTemplateModal() {
                this.assignTemplateSubmitting = false;
                this.assignTemplateModalOpen = true;
                this._assignWire?.openAssignTemplateModal()?.then?.(() => {
                    this.$dispatch('assign-template-picker-sync');
                });
            },
            submitAssignTemplate() {
                if (this.assignTemplateSubmitting || ! this._assignWire) {
                    return;
                }
                this.assignTemplateSubmitting = true;
                return this._assignWire.assignSelectedTemplate().finally(() => {
                    this.assignTemplateSubmitting = false;
                });
            },
        }"
    x-on:close-assign-template-modal.window="assignTemplateModalOpen = false; typeof assignTemplateDraftHandleSaved === 'function' && assignTemplateDraftHandleSaved(_assignWire)"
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
        // Captured before teleport — body-teleported $wire resolves to CaseSessionPanel.
        _assignWire: null,
        init() {
            // Prefer this element's wire:id — nested under CaseSessionPanel, bare $wire
            // from teleported modals resolves to the parent panel.
            const wireId = this.$el?.getAttribute?.('wire:id');
            this._assignWire = wireId && window.Livewire
                ? window.Livewire.find(wireId)
                : this.$wire;

            // Drop orphaned body-teleported assign overlays from older renders that
            // still carry wire:model="assignPickerTemplateId" and spam CaseSessionPanel.
            document.querySelectorAll('body > .tl-modal-overlay, body > .tm-overlay').forEach((overlay) => {
                if (overlay.querySelector('[wire\\:model="assignPickerTemplateId"]')) {
                    overlay.remove();
                }
            });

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
            return this.assignTemplateDraftPrepareOpen(this._assignWire, async (hasDraft) => {
                if (! hasDraft) {
                    await this._assignWire.openAssignTemplateModal();
                }
            }).then(() => {
                this.$dispatch('assign-template-picker-sync');
            });
        },
        submitAssignTemplate() {
            if (this.assignTemplateSubmitting || ! this._assignWire) {
                return;
            }

            this.assignTemplateSubmitting = true;

            return this._assignWire.assignSelectedTemplate().finally(() => {
                this.assignTemplateSubmitting = false;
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
      // Keep modals inside this island (no body teleport) so Livewire never
      // rebinds picker fields onto CaseSessionPanel during payment/exercise mounts.
      'skipModals' => true,
  ])

  @include('filament.physio.patients.partials.assign-template-modal', [
      'teleportAssignModal' => false,
  ])
  @include('filament.physio.patients.partials.remove-assigned-template-modal', [
      'teleportRemoveAssignedModal' => false,
  ])

  @if ($fillingEntryId)
    @include('filament.physio.patients.partials.fill-template-modal', ['case' => $case])
  @endif
</div>
@endif
