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
        ? 'Fill any questions that are still open. Saved answers stay read-only.'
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
        deleteAnswerOpen: false,
        deleteResponseOpen: false,
        deleteAnswerSubmitting: false,
        deleteResponseSubmitting: false,
        deleteAnswerFieldId: null,
        openDeleteAnswer(fieldId) {
            this.deleteAnswerFieldId = fieldId;
            this.deleteAnswerOpen = true;
        },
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
                            $fieldReadOnly = $this->fillFieldIsReadOnly($fillingEntry, $field);
                        @endphp
                        @include('filament.physio.templates.partials.template-field-render', [
                            'field' => $field,
                            'fieldId' => $fieldId,
                            'mode' => $renderMode,
                            'disabled' => ! $canEdit || $fieldReadOnly,
                            'fieldValue' => $liveValue,
                            'selectedScale' => is_scalar($liveValue) ? (string) $liveValue : '',
                            'options' => $needsOptions ? $this->selectOptionsForField($field) : [],
                            'scaleConfig' => $fieldType === 'scale' ? $this->scaleConfigForField($field) : ['min' => 0, 'max' => 10, 'step' => 1],
                            'gridConfig' => $fieldType === 'grid' ? $this->gridConfigForField($field) : ['rows' => [], 'columns' => [], 'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null]],
                            'hasError' => isset($this->fillFieldErrors[$fieldId]),
                            'errorMessage' => $this->fillFieldErrors[$fieldId] ?? null,
                            'showDeleteAnswer' => $canEdit && $fieldReadOnly,
                            'wireKey' => 'fill-field-'.$fieldId,
                        ])
                    @empty
                        <p class="tpl-fillout-preview tpl-fillout-preview--subtle">This template has no questions yet.</p>
                    @endforelse
                @endif
            </div>

            <div class="tm-footer">
                @if ($canEdit)
                    <button
                        type="button"
                        class="tm-btn tm-btn--danger"
                        x-on:click="deleteResponseOpen = true"
                        x-bind:disabled="fillSaving || deleteAnswerSubmitting || deleteResponseSubmitting"
                    >
                        Delete response
                    </button>
                @endif
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-on:click="closeFill()"
                    x-bind:disabled="fillSaving || deleteAnswerSubmitting || deleteResponseSubmitting"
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

    <x-confirm-modal
        title="Delete this answer?"
        subtitle="The question stays on this form and can be filled again."
        dialog-id="delete-fill-answer"
        alpine-show="deleteAnswerOpen"
        alpine-close-method="deleteAnswerOpen = false"
        lock-when="deleteAnswerSubmitting"
        variant="alert"
        :teleport="$teleportFillModal"
    >
        <p class="tm-confirm-text">This removes the saved answer. Other answers on this response stay.</p>
        <x-slot:footer>
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="deleteAnswerOpen = false"
                x-bind:disabled="deleteAnswerSubmitting"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="deleteAnswerSubmitting"
                x-on:click="
                    deleteAnswerSubmitting = true;
                    fillWire().deleteFillAnswer(deleteAnswerFieldId).finally(() => {
                        deleteAnswerSubmitting = false;
                        deleteAnswerOpen = false;
                    });
                "
            >
                <x-loading.busy-button
                    alpine-busy="deleteAnswerSubmitting"
                    idle-label="Delete answer"
                    busy-label="Deleting…"
                />
            </button>
        </x-slot:footer>
    </x-confirm-modal>

    <x-confirm-modal
        title="Delete this response?"
        subtitle="The assignment and every answer on it will be removed."
        dialog-id="delete-fill-response"
        alpine-show="deleteResponseOpen"
        alpine-close-method="deleteResponseOpen = false"
        lock-when="deleteResponseSubmitting"
        variant="alert"
        :teleport="$teleportFillModal"
    >
        <p class="tm-confirm-text">This cannot be undone. A question unlocks for editing only when no response still has an answer.</p>
        <x-slot:footer>
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="deleteResponseOpen = false"
                x-bind:disabled="deleteResponseSubmitting"
            >
                Cancel
            </button>
            <button
                type="button"
                class="tm-btn tm-btn--danger"
                x-bind:disabled="deleteResponseSubmitting"
                x-on:click="
                    deleteResponseSubmitting = true;
                    fillWire().deleteFillResponse().finally(() => {
                        deleteResponseSubmitting = false;
                        deleteResponseOpen = false;
                    });
                "
            >
                <x-loading.busy-button
                    alpine-busy="deleteResponseSubmitting"
                    idle-label="Delete response"
                    busy-label="Deleting…"
                />
            </button>
        </x-slot:footer>
    </x-confirm-modal>
</div>
