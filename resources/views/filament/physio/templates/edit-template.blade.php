@php
    use App\Domains\Templates\Enums\TemplateFieldType;
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
    @endpush

    <div class="templates-page template-builder-page">
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        <header class="templates-page__header">
            <div>
                <h1 class="templates-page__title">{{ $this->getTitle() }}</h1>
                <p class="templates-page__subtitle">Build questions and structure for a reusable patient form.</p>
            </div>
        </header>

        <div class="builder-layout">
            <div class="builder-main">
                <div class="template-card builder-card">
                    <div class="builder-card-header">
                        <div>
                            <p class="templates-eyebrow">Template Details</p>
                            <h2 class="template-title">{{ $this->isEditing() ? 'Update template' : 'New template' }}</h2>
                        </div>
                    </div>
                    <div class="builder-form-grid">
                        <div class="builder-field">
                            <label for="template-name">Template Name</label>
                            <input id="template-name" type="text" wire:model="newTemplate_name" x-name-capitalize>
                            @error('newTemplate_name')
                                <p class="template-preview-note" style="color: var(--physio-danger);">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="builder-field builder-field--inline">
                            <span>Applies to</span>
                            <label class="template-applies-toggle">
                                <input type="checkbox" wire:model.live="newTemplate_appliesToCase">
                                <svg class="template-applies-toggle__icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.312a1 1 0 0 1-1.42 0L3.29 9.224a1 1 0 1 1 1.42-1.408l4.04 4.073 6.54-6.593a1 1 0 0 1 1.414-.006Z" clip-rule="evenodd" />
                                </svg>
                                <span>Case</span>
                            </label>
                            <label class="template-applies-toggle">
                                <input type="checkbox" wire:model.live="newTemplate_appliesToSession">
                                <svg class="template-applies-toggle__icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.312a1 1 0 0 1-1.42 0L3.29 9.224a1 1 0 1 1 1.42-1.408l4.04 4.073 6.54-6.593a1 1 0 0 1 1.414-.006Z" clip-rule="evenodd" />
                                </svg>
                                <span>Session</span>
                            </label>
                            @error('newTemplate_appliesToCase')
                                <p class="template-preview-note" style="color: var(--physio-danger);">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="builder-field full-width">
                            <label for="template-description">Template Description</label>
                            <textarea id="template-description" rows="3" wire:model="newTemplate_desc"></textarea>
                            @error('newTemplate_desc')
                                <p class="template-preview-note" style="color: var(--physio-danger);">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="template-card builder-card">
                    <div class="builder-card-header">
                        <div>
                            <p class="templates-eyebrow">Questions</p>
                            <h2 class="template-title">Questions Builder</h2>
                        </div>
                        <button type="button" class="add-question-btn" wire:click="addField">
                            + Add Question
                        </button>
                    </div>

                    @if ($this->fieldsAreLocked())
                        <div class="builder-summary-note" style="margin-bottom: 18px;">
                            {{ $this->lockedFieldsMessage() }}
                        </div>
                    @endif

                    @if ($newTemplate_fields === [])
                        <div class="template-details-empty">
                            <p class="template-details-empty-title">No questions yet</p>
                            <p class="template-details-empty-copy">Start with a blank template and add only the questions you need.</p>
                            <button type="button" class="add-question-btn add-question-btn--empty" wire:click="addField">
                                + Add Question
                            </button>
                        </div>
                    @else
                        <div class="questions-builder-list" x-data="{ dragIndex: null, dragOverIndex: null }">
                            @foreach ($newTemplate_fields as $index => $field)
                                @php $fieldContentLocked = $this->fieldContentIsLocked($field); @endphp
                                <div
                                    class="question-card question-card-active"
                                    wire:key="builder-field-{{ $field['id'] ?? 'new-'.$index }}"
                                    :class="{ 'question-card--drag-over': dragOverIndex === {{ $index }} }"
                                    x-on:dragover.prevent="dragOverIndex = {{ $index }}"
                                    x-on:dragleave="dragOverIndex = (dragOverIndex === {{ $index }} ? null : dragOverIndex)"
                                    x-on:drop.prevent="if (dragIndex !== null && dragIndex !== {{ $index }}) { $wire.reorderField(dragIndex, {{ $index }}) }; dragIndex = null; dragOverIndex = null"
                                >
                                    <div class="question-card-header">
                                        <div class="question-card-left">
                                            <div
                                                class="drag-handle"
                                                aria-hidden="true"
                                                draggable="true"
                                                x-on:dragstart="dragIndex = {{ $index }}"
                                                x-on:dragend="dragIndex = null; dragOverIndex = null"
                                            >
                                                <span></span><span></span><span></span>
                                                <span></span><span></span><span></span>
                                            </div>
                                            <div class="question-card-content">
                                                <input
                                                    type="text"
                                                    class="question-title-input"
                                                    wire:model="newTemplate_fields.{{ $index }}.label"
                                                    placeholder="Untitled question"
                                                    @disabled($fieldContentLocked)
                                                >
                                                <div class="question-card-meta">
                                                    <span class="question-type-badge">
                                                        {{ TemplateFieldType::tryFrom($field['type'])?->label() ?? 'Question' }}
                                                    </span>
                                                    <span class="question-card-order">Question {{ $loop->iteration }}</span>
                                                    @if ($fieldContentLocked)
                                                        <span class="question-type-badge question-type-badge--locked" title="This question has existing patient answers, so its wording and type can't change.">Locked</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                        <label class="toggle">
                                            <input
                                                type="checkbox"
                                                wire:model="newTemplate_fields.{{ $index }}.required"
                                                @disabled(($field['type'] ?? '') === TemplateFieldType::Section->value || $fieldContentLocked)
                                            >
                                            <span class="toggle-track"></span>
                                            <span class="toggle-label">Required</span>
                                        </label>
                                    </div>

                                    <div class="question-edit-body">
                                        <div class="builder-field full-width">
                                            <label for="question-type-{{ $index }}">Question Type</label>
                                            <select
                                                id="question-type-{{ $index }}"
                                                wire:model.live="newTemplate_fields.{{ $index }}.type"
                                                @disabled($fieldContentLocked)
                                            >
                                                @foreach (TemplateFieldType::creatable() as $fieldType)
                                                    <option value="{{ $fieldType->value }}">{{ $fieldType->label() }}</option>
                                                @endforeach
                                            </select>
                                            @error('newTemplate_fields.'.$index.'.type')
                                                <p class="template-preview-note" style="color: var(--physio-danger);">{{ $message }}</p>
                                            @enderror
                                        </div>

                                        @if (in_array($field['type'] ?? '', TemplateFieldType::optionBearingValues(), true))
                                            <div class="inline-options-editor">
                                                @foreach ($field['options'] ?? [] as $optionIndex => $option)
                                                    <div class="inline-option-row">
                                                        <span class="inline-option-bullet"></span>
                                                        <input
                                                            type="text"
                                                            class="inline-option-input"
                                                            wire:model="newTemplate_fields.{{ $index }}.options.{{ $optionIndex }}"
                                                            placeholder="Option value"
                                                            @disabled($fieldContentLocked)
                                                        >
                                                        @unless ($fieldContentLocked)
                                                            <button type="button" class="secondary-btn" wire:click="removeFieldOption({{ $index }}, {{ $optionIndex }})">
                                                                Remove
                                                            </button>
                                                        @endunless
                                                    </div>
                                                @endforeach
                                                @unless ($fieldContentLocked)
                                                    <button type="button" class="add-option-link" wire:click="addFieldOption({{ $index }})">
                                                        + Add option
                                                    </button>
                                                @endunless
                                                @error('newTemplate_fields.'.$index.'.options')
                                                    <p class="template-preview-note" style="color: var(--physio-danger);">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        @endif

                                        @if (TemplateFieldType::tryFrom($field['type'] ?? '')?->bearsScaleConfig())
                                            <div class="builder-form-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr)); margin-top: 16px;">
                                                <div class="builder-field">
                                                    <label>Min</label>
                                                    <input type="number" wire:model="newTemplate_fields.{{ $index }}.scale_min" @disabled($fieldContentLocked)>
                                                </div>
                                                <div class="builder-field">
                                                    <label>Max</label>
                                                    <input type="number" wire:model="newTemplate_fields.{{ $index }}.scale_max" @disabled($fieldContentLocked)>
                                                </div>
                                                <div class="builder-field">
                                                    <label>Step</label>
                                                    <input type="number" min="1" wire:model="newTemplate_fields.{{ $index }}.scale_step" @disabled($fieldContentLocked)>
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                    <div class="question-actions">
                                        <button type="button" wire:click="confirmRemoveField({{ $index }})">Delete</button>
                                    </div>

                                    <div class="question-insert-bar">
                                        <button
                                            type="button"
                                            class="question-insert-btn"
                                            wire:click="addFieldAfter({{ $index }})"
                                        >
                                            + Add question
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @error('newTemplate_fields')
                        <p class="template-preview-note" style="color: var(--physio-danger); margin-top: 14px;">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <aside class="builder-sidebar">
                <div class="template-card builder-sidebar-card">
                    <div class="builder-card-header">
                        <div>
                            <p class="templates-eyebrow">Progress</p>
                            <h2 class="template-title">Template Summary</h2>
                        </div>
                    </div>
                    <div class="template-meta builder-summary-meta">
                        <span id="summary-total-questions">{{ $this->summaryTotalQuestions() }} question{{ $this->summaryTotalQuestions() === 1 ? '' : 's' }} total</span>
                        <span id="summary-required-questions">{{ $this->summaryRequiredQuestions() }} required</span>
                        <span>{{ $this->isEditing() ? 'Editing existing template' : 'Draft not saved yet' }}</span>
                    </div>
                    <div class="builder-summary-note">
                        Preview the template before saving to check question order and wording. Use the actions bar at the bottom of the page to preview or save.
                    </div>
                </div>
            </aside>
        </div>

        <div class="builder-footer">
            <div class="builder-footer-copy">
                Review the layout, preview the flow, then save when you are ready.
            </div>
            <div class="builder-footer-actions">
                <a href="{{ $this->cancelUrl() }}" class="secondary-btn" wire:navigate="false">Cancel</a>
                <button type="button" class="secondary-btn" wire:click="previewTemplate">Preview Template</button>
                <button type="button" class="create-template-btn" wire:click="saveTemplate">
                    {{ $this->isEditing() ? 'Save Changes' : 'Save Template' }}
                </button>
            </div>
        </div>

        @if ($showRemoveFieldModal)
            <template x-teleport="body">
                <div
                    class="template-action-modal-backdrop"
                    wire:click.self="closeRemoveFieldModal"
                >
                    <div class="template-action-modal">
                        <h2 class="template-action-modal__title">Delete this question?</h2>
                        <p class="template-action-modal__body">
                            @if ($this->pendingRemoveFieldIsLocked())
                                "{{ $this->pendingRemoveFieldLabel() }}" has existing patient answers, so it will be archived instead of deleted once you save — its answer history is kept, but it will no longer appear on this template.
                            @else
                                "{{ $this->pendingRemoveFieldLabel() }}" will be removed from this template. This can't be undone once you save.
                            @endif
                        </p>
                        <div class="template-action-modal__actions">
                            <button
                                type="button"
                                wire:click="closeRemoveFieldModal"
                                class="template-action-modal__btn template-action-modal__btn--cancel"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                wire:click="performRemoveField"
                                class="template-action-modal__btn template-action-modal__btn--confirm"
                            >
                                Delete question
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        @endif
    </div>
</x-filament::page>
