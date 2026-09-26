{{--
    Session assigned templates island (H6 Phase 7).
    Owns assign / remove / fill Alpine + Concern state; case context stays on PatientCaseDetail.
--}}
@php
    $case = $this->case;
    $sessionId = (int) $this->sessionId;
    $sessionTemplatesLivewireId = $this->getId();
@endphp

{{-- Unconditional single root so Livewire can stamp wire:id on this element. --}}
<div
    class="psd-session-templates-island"
    data-session-assigned-templates="{{ $sessionId }}"
    x-data="window.physioSessionAssignedTemplatesPage
        ? physioSessionAssignedTemplatesPage(@js($sessionId), @js($sessionTemplatesLivewireId))
        : {
            assignTemplateModalOpen: false,
            assignTemplateSubmitting: false,
            removeAssignedTemplateModalOpen: false,
            removeAssignedTemplateSubmitting: false,
            get _assignWire() {
                return this.$el?.__tlAssignWire ?? window.Livewire?.find(@js($sessionTemplatesLivewireId)) ?? null;
            },
            bindAssignWire() {
                const wire = window.Livewire?.find(@js($sessionTemplatesLivewireId)) ?? null;
                if (this.$el) {
                    this.$el.__tlAssignWire = wire;
                }
                return wire;
            },
            init() {
                this.bindAssignWire();
            },
            openAssignTemplateModal() {
                const wire = this.bindAssignWire();
                this.assignTemplateSubmitting = false;
                this.assignTemplateModalOpen = true;
                if (! wire || typeof wire.call !== 'function') {
                    return;
                }
                wire.call('openAssignTemplateModal').then(() => {
                    this.$dispatch('assign-template-picker-sync');
                });
            },
            submitAssignTemplate() {
                const wire = this.bindAssignWire();
                if (this.assignTemplateSubmitting || ! wire || typeof wire.call !== 'function') {
                    return;
                }
                const combobox = this.$el.querySelector('.at-template-combobox');
                const selectedId = combobox?._x_dataStack?.[0]?.selectedId ?? null;
                if (selectedId == null || selectedId === '') {
                    return;
                }
                this.assignTemplateSubmitting = true;
                return wire.set('assignPickerTemplateId', Number(selectedId), false)
                    .then(() => wire.call('assignSelectedTemplate'))
                    .finally(() => {
                        this.assignTemplateSubmitting = false;
                    });
            },
        }"
    x-on:close-assign-template-modal.window="assignTemplateModalOpen = false; typeof assignTemplateDraftHandleSaved === 'function' && assignTemplateDraftHandleSaved(_assignWire)"
    x-on:session-open-assign-template="openAssignTemplateModal()"
    x-on:open-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'session') removeAssignedTemplateModalOpen = true"
    x-on:close-remove-assigned-template-modal.window="if (($event.detail.context ?? null) === 'session') { removeAssignedTemplateModalOpen = false; removeAssignedTemplateSubmitting = false }"
    x-on:open-fill-template-modal.window="if (($event.detail.context ?? null) === 'session') { $nextTick(() => { $store.fillTemplateModal.openFor('session') }) }"
    x-on:close-fill-template-modal.window="if (($event.detail.context ?? null) === 'session') { $store.fillTemplateModal.closeFor('session') }"
    x-effect="window.theralinkBodyScrollLock?.syncOwner('session-templates-{{ $sessionId }}', (assignTemplateModalOpen || removeAssignedTemplateModalOpen || ($store.fillTemplateModal && $store.fillTemplateModal.isOpenFor('session'))))"
>
@if ($case !== null)
@include('filament.physio.patients.partials.fill-template-modal-store')

@script
<script>
(() => {
    const sessionId = @js($sessionId);
    const livewireId = @js($sessionTemplatesLivewireId);

    window.physioSessionAssignedTemplatesPage = (boundSessionId = sessionId, boundLivewireId = livewireId) => {
        // Keep $wire off Alpine reactive state — Alpine's Proxy wraps break Livewire method traps
        // ("openAssignTemplateModal is not a function").
        let assignWire = null;

        const bindAssignWire = (alpine) => {
            const host = alpine?.$el ?? null;
            const wireId = host?.getAttribute?.('wire:id') || boundLivewireId;
            assignWire = (wireId && window.Livewire) ? window.Livewire.find(wireId) : null;
            if (host) {
                host.__tlAssignWire = assignWire;
            }

            return assignWire;
        };

        return {
            assignTemplateModalOpen: false,
            assignTemplateSubmitting: false,
            removeAssignedTemplateModalOpen: false,
            removeAssignedTemplateSubmitting: false,
            get _assignWire() {
                return assignWire;
            },
            bindAssignWire() {
                return bindAssignWire(this);
            },
            init() {
                bindAssignWire(this);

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
                const wire = bindAssignWire(this);
                if (! wire || typeof wire.call !== 'function') {
                    return;
                }

                this.assignTemplateSubmitting = false;
                this.assignTemplateModalOpen = true;

                return this.assignTemplateDraftPrepareOpen(wire, async (hasDraft) => {
                    if (! hasDraft) {
                        await wire.call('openAssignTemplateModal');
                    }
                }).then(() => {
                    this.$dispatch('assign-template-picker-sync');
                });
            },
            submitAssignTemplate() {
                const wire = bindAssignWire(this);
                if (this.assignTemplateSubmitting || ! wire || typeof wire.call !== 'function') {
                    return;
                }

                const combobox = this.$el.querySelector('.at-template-combobox');
                const selectedId = combobox?._x_dataStack?.[0]?.selectedId ?? null;
                if (selectedId == null || selectedId === '') {
                    return;
                }

                this.assignTemplateSubmitting = true;

                // Combobox used to write via $root._assignWire (wrong root) — set explicitly.
                return wire.set('assignPickerTemplateId', Number(selectedId), false)
                    .then(() => wire.call('assignSelectedTemplate'))
                    .finally(() => {
                        this.assignTemplateSubmitting = false;
                    });
            },
        };
    };
})();
</script>
@endscript

  @include('filament.physio.patients.partials.assigned-templates-section', [
      'sectionThemeClass' => 'psd-templates-card',
      'anchorId' => 'session-assigned-templates',
      'scrollEvent' => 'scroll-to-session-templates',
      'case' => $case,
      'skipModals' => true,
      'assignOpenExpression' => '$dispatch(\'session-open-assign-template\')',
  ])

  @include('filament.physio.patients.partials.assign-template-modal', [
      'teleportAssignModal' => false,
  ])
  @include('filament.physio.patients.partials.remove-assigned-template-modal', [
      'teleportRemoveAssignedModal' => false,
  ])

  @if ($fillingEntryId)
    @include('filament.physio.patients.partials.fill-template-modal', [
        'case' => $case,
        // Nested under CaseSessionPanel — Alpine body teleport breaks $wire for fill/save.
        'teleportFillModal' => false,
    ])
  @endif
@endif
</div>
