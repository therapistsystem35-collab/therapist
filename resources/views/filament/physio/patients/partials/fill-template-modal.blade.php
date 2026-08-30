@php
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
                    <x-heroicon-o-x-mark class="size-4" />
                </button>
            </header>

            @if ($fillingEntry !== null)
                <div class="tpl-fillout-body">
                    <script type="application/json" id="template-survey-fill-schema">@json($this->fillSurveySchema())</script>
                    <script type="application/json" id="template-survey-fill-data">@json($this->fillSurveyData())</script>
                    <div wire:ignore>
                        <div
                            id="template-survey-fill-host"
                            class="tpl-survey-preview tpl-survey-fill-host"
                            data-livewire-id="{{ $_instance->getId() }}"
                            aria-label="Assigned template form"
                        ></div>
                    </div>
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
