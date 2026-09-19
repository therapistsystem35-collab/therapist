@php
    $fillingEntry = $this->fillingEntry;
    $isCaseClosed = ($case->status ?? null) === 'closed';
    $saveStatusKey = $this->fillSaveStatusKey();
    $isPreviewMode = $this->isFillModalPreview();
    $canEdit = ! $isPreviewMode && ! $isCaseClosed;
    $isDirty = (bool) $this->fillIsDirty;
    $renderMode = $canEdit ? 'fill' : 'preview';
    $customFillLayout = $fillingEntry !== null ? $this->fillLayoutView() : null;
    $modalTitle = $fillingEntry !== null ? $this->entryDisplayName($fillingEntry) : 'Template details';
    $modalSubtitle = $canEdit
        ? 'Review answers and edit directly. Save when you are done making changes.'
        : 'Review the saved answers. This case is closed, so answers are read-only.';
    $modalClass = trim('tm-modal--wide tpl-fillout-modal'.($customFillLayout !== null ? ' tpl-fillout-modal--custom-layout' : ''));
    $teleportFillModal = (bool) ($teleportFillModal ?? true);
    $fillLivewireId = $this->getId();
    $fillModalContext = $this->templateAssignmentContext();
    // Precompute — @js() inside <x-*> attribute strings is left literal by Blade.
    $fillAlpineShow = '$store.fillTemplateModal.isOpenFor('.\Illuminate\Support\Js::from($fillModalContext).')';
    $fillContextJs = \Illuminate\Support\Js::from($fillModalContext);
@endphp

{{-- Pattern A chrome — field body keeps tpl-fillout-* styles; drop slide-over backdrop. --}}
<div
    data-fill-template-host
    x-data="{
        fillSaving: false,
        fillWire() {
            const host = this.$el.closest('[data-session-assigned-templates]');
            if (host?.__tlAssignWire) {
                return host.__tlAssignWire;
            }
            if (window.Livewire) {
                return window.Livewire.find(@js($fillLivewireId)) ?? this.$wire;
            }
            return this.$wire;
        },
        async saveFill() {
            if (this.fillSaving) {
                return;
            }
            this.fillSaving = true;
            try {
                await this.fillWire().call('saveFillTemplateAnswers');
            } finally {
                this.fillSaving = false;
            }
        },
        closeFill() {
            if (this.fillSaving) {
                return;
            }
            $store.fillTemplateModal.closeFor({{ $fillContextJs }});
            this.fillWire().call('resetFillTemplateModal');
        },
    }"
>
    <x-form-modal
        :title="$modalTitle"
        :subtitle="$modalSubtitle"
        :alpine-show="$fillAlpineShow"
        alpine-close-method="closeFill()"
        lock-when="fillSaving"
        dialog-id="fill-template"
        :modal-class="$modalClass"
        :teleport="$teleportFillModal"
    >
        @if ($saveStatusKey !== 'idle')
            <p
                class="tpl-fillout-header__status tpl-fillout-header__status--{{ $saveStatusKey }}"
                wire:key="fill-save-status-{{ $saveStatusKey }}-{{ $fillSaveInFlight }}-{{ $isDirty ? '1' : '0' }}"
            >
                {{ $this->fillSaveStatusLabel() }}
            </p>
        @endif

        @if ($fillingEntry !== null)
            <div class="tpl-fillout-body" aria-label="Assigned template form">
                @if ($customFillLayout)
                    @include($customFillLayout, [
                        'fillingEntry' => $fillingEntry,
                        'canEdit' => $canEdit,
                        'fillAnswers' => $this->fillAnswers,
                        'fillFieldErrors' => $this->fillFieldErrors,
                    ])
                @else
                    @forelse ($this->displayFieldsForEntry($fillingEntry) as $field)
                        @php
                            $fieldId = (int) $field->id;
                            $liveValue = $this->fillAnswers[$fieldId] ?? $this->fieldAnswerValue($fillingEntry, $field);
                            $fieldType = (string) $field->type;
                            $needsOptions = in_array($fieldType, ['select', 'multiselect'], true);
                        @endphp
                        @include('filament.physio.templates.partials.template-field-render', [
                            'field' => $field,
                            'fieldId' => $fieldId,
                            'mode' => $renderMode,
                            'disabled' => ! $canEdit,
                            'fieldValue' => $liveValue,
                            'selectedScale' => is_scalar($liveValue) ? (string) $liveValue : '',
                            'options' => $needsOptions ? $this->selectOptionsForField($field) : [],
                            'scaleConfig' => $fieldType === 'scale' ? $this->scaleConfigForField($field) : ['min' => 0, 'max' => 10, 'step' => 1],
                            'gridConfig' => $fieldType === 'grid' ? $this->gridConfigForField($field) : ['rows' => [], 'columns' => [], 'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null]],
                            'hasError' => isset($this->fillFieldErrors[$fieldId]),
                            'errorMessage' => $this->fillFieldErrors[$fieldId] ?? null,
                            'wireKey' => 'fill-field-'.$fieldId,
                        ])
                    @empty
                        <p class="tpl-fillout-preview tpl-fillout-preview--subtle">This template has no questions yet.</p>
                    @endforelse
                @endif
            </div>

            <div class="tm-footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-on:click="closeFill()"
                    x-bind:disabled="fillSaving"
                >
                    Close
                </button>

                @if ($canEdit && $isDirty)
                    <button
                        type="button"
                        class="tm-btn tm-btn--primary"
                        x-on:click="saveFill()"
                        x-bind:disabled="fillSaving"
                    >
                        <x-loading.busy-button
                            alpine-busy="fillSaving"
                            idle-label="Save"
                            busy-label="Saving…"
                        />
                    </button>
                @endif
            </div>
        @endif
    </x-form-modal>
</div>
