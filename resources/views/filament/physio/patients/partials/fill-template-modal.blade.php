@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    $fillingEntry = $this->fillingEntry;
    $isCaseClosed = ($case->status ?? null) === 'closed';
    $saveStatusKey = $this->fillSaveStatusKey();
    $isPreviewMode = $this->isFillModalPreview();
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
        <div class="tpl-fillout-panel" wire:click.stop x-on:click.stop>
            <header class="tpl-fillout-header">
                <div class="tpl-fillout-header__main">
                    <h2 id="fill-template-title" class="tpl-fillout-header__title">
                        {{ $fillingEntry !== null ? $this->entryDisplayName($fillingEntry) : 'Template details' }}
                    </h2>
                    <p class="tpl-fillout-header__copy">
                        {{ $isPreviewMode ? 'Review the saved answers without entering edit mode.' : 'Answers save automatically as you work.' }}
                    </p>
                    <span
                        class="tpl-fillout-header__status tpl-fillout-header__status--{{ $saveStatusKey }}"
                        wire:key="fill-save-status-{{ $saveStatusKey }}-{{ $fillSaveInFlight }}"
                    >
                        {{ $this->fillSaveStatusLabel() }}
                    </span>
                </div>
                <button
                    type="button"
                    class="tpl-fillout-close"
                    x-on:click="$store.fillTemplateModal.open = false; $wire.resetFillTemplateModal()"
                    aria-label="Close"
                >
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12"/>
                    </svg>
                </button>
            </header>

            @if ($fillingEntry !== null)
                <div class="tpl-fillout-body">
                    @foreach ($this->displayFieldsForEntry($fillingEntry) as $index => $field)
                        @php
                            $fieldId = (int) $field->id;
                            $fieldType = TemplateFieldType::tryFrom((string) $field->type);
                            $fieldValue = $isPreviewMode
                                ? $this->fieldAnswerValue($fillingEntry, $field)
                                : ($fillAnswers[$fieldId] ?? '');
                            $selectedScale = is_string($fieldValue) ? $fieldValue : '';
                        @endphp

                        @include('filament.physio.templates.partials.template-field-render', [
                            'field' => $field,
                            'mode' => $isPreviewMode ? 'preview' : 'fill',
                            'fieldId' => $fieldId,
                            'fieldKey' => ($isPreviewMode ? 'preview-' : 'fill-').$fieldId,
                            'wireKey' => ($isPreviewMode ? 'preview-field-' : 'fill-field-').$fieldId,
                            'options' => $fieldType?->bearsOptions() ? $this->selectOptionsForField($field) : [],
                            'scaleConfig' => $fieldType?->bearsScaleConfig() ? $this->scaleConfigForField($field) : ['min' => 0, 'max' => 10, 'step' => 1],
                            'gridConfig' => $fieldType?->bearsGridConfig() ? $this->gridConfigForField($field) : null,
                            'hasError' => isset($fillFieldErrors[$fieldId]),
                            'errorMessage' => $fillFieldErrors[$fieldId] ?? null,
                            'disabled' => $isCaseClosed || $isPreviewMode,
                            'fieldValue' => $fieldValue,
                            'selectedScale' => $selectedScale,
                        ])
                    @endforeach
                </div>

                <footer class="tpl-fillout-footer">
                    @if ($isPreviewMode && ! $isCaseClosed)
                        <button
                            type="button"
                            class="tpl-fillout-secondary-btn"
                            wire:click="switchFillTemplateModalToEdit"
                        >
                            Edit answers
                        </button>
                    @endif
                    <button
                        type="button"
                        class="tpl-fillout-done-btn"
                        x-on:click="$store.fillTemplateModal.open = false; $wire.resetFillTemplateModal()"
                    >
                        Done
                    </button>
                </footer>
            @endif
        </div>
    </div>
</template>
