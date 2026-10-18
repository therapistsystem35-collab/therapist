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
    wire:key="fill-template-host-{{ $fillingEntry?->id ?? 'none' }}"
    data-fill-status="{{ $saveStatusKey === 'idle' ? '' : $this->fillSaveStatusLabel() }}"
    x-data="{
        fillSaving: false,
        fillSaveState: 'idle',
        fillSaveTimer: null,
        locallySaved: false,
        baseStatus: '',
        init() {
            const status = this.$root?.dataset.fillStatus || '';
            this.baseStatus = status;
            this.locallySaved = status === 'Saved';
        },
        deleteResponseOpen: false,
        deleteResponseSubmitting: false,
        closeDeleteResponse() {
            if (this.deleteResponseSubmitting) return;
            this.deleteResponseOpen = false;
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
        fillStatusText() {
            if (this.fillSaveState === 'saving') return 'Saving…';
            if (this.fillSaveState === 'error') return 'Could not save';
            if (this.locallySaved || this.fillSaveState === 'saved') return 'Saved';
            return this.baseStatus || '';
        },
        fillStatusClass() {
            const text = this.fillStatusText();
            if (text === 'Saving…') return 'tpl-fillout-header__status--saving';
            if (text === 'Could not save' || text === 'Some fields need attention') return 'tpl-fillout-header__status--error';
            if (text === 'Saved') return 'tpl-fillout-header__status--saved';
            if (text === 'Unsaved changes') return 'tpl-fillout-header__status--dirty';
            return 'tpl-fillout-header__status--idle';
        },
        noteFillEdit() {
            if (this.fillSaveState === 'saving') return;
            this.locallySaved = false;
            this.baseStatus = 'Unsaved changes';
            if (this.fillSaveState === 'saved' || this.fillSaveState === 'error') {
                this.fillSaveState = 'idle';
            }
        },
        finishFillSaveState(next) {
            if (this.fillSaveTimer) {
                clearTimeout(this.fillSaveTimer);
            }
            this.fillSaveState = next;
            this.fillSaveTimer = setTimeout(() => {
                if (this.fillSaveState === next) {
                    this.fillSaveState = 'idle';
                }
            }, 1000);
        },
        async saveFill() {
            if (this.fillSaving || this.fillSaveState === 'saved') {
                return;
            }
            this.fillSaving = true;
            this.fillSaveState = 'saving';
            try {
                const result = await this.fillWire().call('saveFillTemplateAnswers');
                if (result?.ok) {
                    window.dispatchEvent(new CustomEvent('unsaved-changes-clean', { detail: { key: 'case.fill-template' } }));
                }
                if (result && result.unchanged) {
                    this.fillSaveState = 'idle';
                    return;
                }
                if (result && result.ok) {
                    this.locallySaved = true;
                    this.baseStatus = 'Saved';
                    this.finishFillSaveState('saved');
                    return;
                }
                this.locallySaved = false;
                this.baseStatus = 'Some fields need attention';
                this.finishFillSaveState('error');
            } catch (error) {
                this.locallySaved = false;
                this.baseStatus = 'Could not save';
                this.finishFillSaveState('error');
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
        dirty-key="case.fill-template"
        :modal-class="$modalClass"
        :teleport="$teleportFillModal"
    >
        @if ($saveStatusKey !== 'idle' || $canEdit)
            <div class="tpl-fillout-status-row">
                <p
                    class="tpl-fillout-header__status"
                    x-bind:class="fillStatusClass()"
                    x-show="fillStatusText() !== ''"
                    x-text="fillStatusText()"
                    x-cloak
                >{{ $saveStatusKey === 'idle' ? '' : $this->fillSaveStatusLabel() }}</p>
                @if ($canEdit)
                    <button
                        type="button"
                        class="tpl-fillout-status-row__delete"
                        title="Delete response"
                        aria-label="Delete response"
                        x-on:click="deleteResponseOpen = true"
                        x-bind:disabled="fillSaving || deleteResponseSubmitting"
                    >
                        <x-heroicon-o-trash class="size-4" />
                    </button>
                @endif
            </div>
        @endif

        @if ($fillingEntry !== null)
            <div class="tpl-fillout-body" aria-label="Assigned template form" x-on:input="noteFillEdit()" x-on:change="noteFillEdit()">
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
                    x-bind:disabled="fillSaving || deleteResponseSubmitting"
                >
                    Close
                </button>

                @if ($canEdit && $isDirty)
                    <button
                        type="button"
                        class="tm-btn tm-btn--primary tpl-fillout-save"
                        x-bind:class="{ 'is-saved': fillSaveState === 'saved', 'is-failed': fillSaveState === 'error' }"
                        x-on:click="saveFill()"
                        x-bind:disabled="fillSaving"
                    >
                        <span class="tpl-fillout-save__label" x-bind:hidden="fillSaveState !== 'idle'">Save</span>
                        <span class="tpl-fillout-save__label" x-show="fillSaveState === 'saving'" x-cloak>Saving…</span>
                        <span class="tpl-fillout-save__mark" x-show="fillSaveState === 'saved'" x-cloak>
                            <x-heroicon-o-check class="size-5" />
                            <span class="sr-only">Saved</span>
                        </span>
                        <span class="tpl-fillout-save__mark" x-show="fillSaveState === 'error'" x-cloak>
                            <x-heroicon-o-x-mark class="size-5" />
                            <span class="sr-only">Could not save</span>
                        </span>
                    </button>
                @endif
            </div>
        @endif
    </x-form-modal>

    <x-confirm-modal
        title="Delete this response?"
        subtitle="The assignment and every answer on it will be removed."
        dialog-id="delete-fill-response"
        alpine-show="deleteResponseOpen"
        alpine-close-method="closeDeleteResponse()"
        lock-when="deleteResponseSubmitting"
        variant="alert"
        :teleport="$teleportFillModal"
    >
        <p class="tm-confirm-text">This cannot be undone. A question unlocks for editing only when no response still has an answer.</p>
        <x-slot:footer>
            <button
                type="button"
                class="tm-btn tm-btn--cancel"
                x-on:click="closeDeleteResponse()"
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
