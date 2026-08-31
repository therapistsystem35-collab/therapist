@php
    $fillingEntry = $this->fillingEntry;
    $isCaseClosed = ($case->status ?? null) === 'closed';
    $saveStatusKey = $this->fillSaveStatusKey();
    $isPreviewMode = $this->isFillModalPreview();
    $canEdit = ! $isPreviewMode && ! $isCaseClosed;
    $isDirty = (bool) $this->fillIsDirty;
    $renderMode = $canEdit ? 'fill' : 'preview';
    $customFillLayout = $fillingEntry !== null ? $this->fillLayoutView() : null;
@endphp

<template x-teleport="body">
    <div
        class="tpl-fillout-backdrop"
        x-cloak
        x-show="$store.fillTemplateModal.open"
        x-transition.opacity
        x-on:click.self="$store.fillTemplateModal.open = false; $wire.resetFillTemplateModal()"
        x-on:keydown.escape.window="$store.fillTemplateModal.open = false; $wire.resetFillTemplateModal()"
        role="dialog"
        aria-modal="true"
        aria-labelledby="fill-template-title"
    >
        <div @class(['tpl-fillout-panel', 'tpl-fillout-panel--custom-layout' => $customFillLayout !== null]) wire:click.stop x-on:click.stop>
            <header class="tpl-fillout-header">
                <div class="tpl-fillout-header__main">
                    <h2 id="fill-template-title" class="tpl-fillout-header__title">
                        {{ $fillingEntry !== null ? $this->entryDisplayName($fillingEntry) : 'Template details' }}
                    </h2>
                    <p class="tpl-fillout-header__copy">
                        @if ($canEdit)
                            Review answers and edit directly. Save when you are done making changes.
                        @else
                            Review the saved answers. This case is closed, so answers are read-only.
                        @endif
                    </p>
                    @if ($saveStatusKey !== 'idle')
                        <span
                            class="tpl-fillout-header__status tpl-fillout-header__status--{{ $saveStatusKey }}"
                            wire:key="fill-save-status-{{ $saveStatusKey }}-{{ $fillSaveInFlight }}-{{ $isDirty ? '1' : '0' }}"
                        >
                            {{ $this->fillSaveStatusLabel() }}
                        </span>
                    @endif
                </div>
                <button
                    type="button"
                    class="tpl-fillout-close"
                    x-on:click="$store.fillTemplateModal.open = false; $wire.resetFillTemplateModal()"
                    aria-label="Close"
                >
                    <x-heroicon-o-x-mark class="size-4" />
                </button>
            </header>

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

                <footer class="tpl-fillout-footer">
                    <button
                        type="button"
                        class="tpl-fillout-secondary-btn"
                        x-on:click="$store.fillTemplateModal.open = false; $wire.resetFillTemplateModal()"
                    >
                        Close
                    </button>

                    @if ($canEdit && $isDirty)
                        <button
                            type="button"
                            class="tpl-fillout-done-btn"
                            wire:click="saveFillTemplateAnswers"
                            wire:loading.attr="disabled"
                            wire:target="saveFillTemplateAnswers"
                        >
                            <x-loading.busy-button
                                wire-target="saveFillTemplateAnswers"
                                idle-label="Save"
                                busy-label="Saving…"
                            />
                        </button>
                    @endif
                </footer>
            @endif
        </div>
    </div>
</template>
