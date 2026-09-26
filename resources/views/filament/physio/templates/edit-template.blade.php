@php
    use App\Domains\Templates\Enums\TemplateFieldType;
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/templates.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/template-fillout.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/surveyjs-physio.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/surveyjs-physio.css')) }}" rel="stylesheet">
    @endpush

    @php
        $surveyPreviewJs = public_path('js/filament/physio/template-survey-preview.js');
        $questionsSortableJs = public_path('js/filament/physio/template-questions-sortable.js');
        $questionsReadOnly = $this->questionsReadOnly;
        $showBuilderTabs = $this->isEditing();
    @endphp
    @if (file_exists($surveyPreviewJs))
        <script src="{{ asset('js/filament/physio/template-survey-preview.js') }}?v={{ filemtime($surveyPreviewJs) }}" nonce="{{ $cspNonce ?? '' }}"></script>
    @else
        @vite(['resources/js/filament/physio/template-survey-preview.js'])
    @endif
    @if (file_exists($questionsSortableJs))
        <script data-navigate-once src="{{ asset('js/filament/physio/template-questions-sortable.js') }}?v={{ filemtime($questionsSortableJs) }}" nonce="{{ $cspNonce ?? '' }}"></script>
    @endif

    <div
        class="templates-page template-builder-page"
        x-data="{
            saveSubmitting: false,
            discardSubmitting: false,
            removeSubmitting: false,
            previewModalOpen: false,
            previewFillSubmitting: false,
            patientView: {{ $questionsReadOnly ? 'true' : 'false' }},
            settingsOpen: false,
            questionsReadOnly: {{ $questionsReadOnly ? 'true' : 'false' }},
            activeIndex: {{ count($this->newTemplate_fields) > 0 ? 0 : 'null' }},
            saveStatus: 'idle',
            savedTimer: null,
            markDirty() {
                if (this.questionsReadOnly) return;
                if (this.saveSubmitting || this.discardSubmitting) return;
                if (this.saveStatus === 'saving') return;
                this.saveStatus = 'dirty';
            },
            statusLabel() {
                return ({
                    idle: '',
                    dirty: 'Unsaved changes',
                    saving: 'Saving…',
                    saved: 'Saved',
                    error: 'Could not save',
                })[this.saveStatus] || '';
            },
            saveTemplate() {
                if (this.questionsReadOnly) return;
                if (this.saveSubmitting || this.discardSubmitting) return;
                this.saveSubmitting = true;
                this.saveStatus = 'saving';
                if (this.savedTimer) {
                    clearTimeout(this.savedTimer);
                    this.savedTimer = null;
                }
                $wire.saveTemplate().then(() => {
                    this.saveStatus = 'saved';
                    this.savedTimer = setTimeout(() => {
                        if (this.saveStatus === 'saved') this.saveStatus = 'idle';
                    }, 2200);
                }).catch(() => {
                    this.saveStatus = 'error';
                }).finally(() => {
                    this.saveSubmitting = false;
                });
            },
            discardChanges() {
                if (this.questionsReadOnly) return;
                if (this.saveSubmitting || this.discardSubmitting) return;
                if (this.saveStatus === 'dirty' || this.saveStatus === 'error') {
                    const ok = window.confirm(
                        'Discard unsaved edits to this template? Question order, wording, and details changes on this page will be lost.',
                    );
                    if (!ok) return;
                }
                this.discardSubmitting = true;
                this.saveStatus = 'idle';
                $wire.discardUnsavedChanges().finally(() => {
                    this.discardSubmitting = false;
                    this.activeIndex = ($wire.newTemplate_fields || []).length > 0 ? 0 : null;
                });
            },
            openPreview() {
                if (this.saveSubmitting || this.discardSubmitting || this.previewFillSubmitting) return;
                $wire.previewTemplate().then(() => {
                    this.previewModalOpen = true;
                }).catch(() => {});
            },
            closePreviewModal() {
                if (this.previewFillSubmitting) return;
                this.previewModalOpen = false;
                $wire.resetPreviewFill();
            },
            submitPreviewFill() {
                if (this.previewFillSubmitting) return;
                this.previewFillSubmitting = true;
                const data = window.TheraLinkTemplateSurvey?.getData?.() || {};
                $wire.completePreviewFill(data).finally(() => {
                    this.previewFillSubmitting = false;
                });
            },
            addQuestion(type) {
                if (this.questionsReadOnly) return;
                const promise = type
                    ? $wire.addFieldOfType(type)
                    : $wire.addField();
                promise.then(() => {
                    this.markDirty();
                    this.activeIndex = ($wire.newTemplate_fields || []).length - 1;
                    this.patientView = false;
                });
            },
            addAfterActive() {
                if (this.questionsReadOnly) return;
                if (this.activeIndex === null || this.activeIndex === undefined) {
                    this.addQuestion(null);
                    return;
                }
                $wire.addFieldAfter(this.activeIndex).then(() => {
                    this.markDirty();
                    this.activeIndex = this.activeIndex + 1;
                    this.patientView = false;
                });
            },
            duplicateActive(index) {
                if (this.questionsReadOnly) return;
                $wire.duplicateField(index).then(() => {
                    this.markDirty();
                    this.activeIndex = index + 1;
                });
            },
            persistQuestionOrder(keys, draggedKey) {
                if (this.questionsReadOnly || this.patientView) return;
                if (!Array.isArray(keys) || keys.length === 0) return;
                $wire.reorderFieldsByKeys(keys).then(() => {
                    this.markDirty();
                    const idx = keys.indexOf(draggedKey);
                    if (idx >= 0) this.activeIndex = idx;
                });
            },
            init() {
                if (this.questionsReadOnly) {
                    this.patientView = true;
                }
                window.addEventListener('theralink-template-designer-changed', () => this.markDirty());
                if (window.Livewire) {
                    Livewire.on('close-template-survey-preview', () => {
                        this.previewModalOpen = false;
                    });
                }
            },
        }"
        x-on:keydown.window="
            if (questionsReadOnly) return;
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                saveTemplate();
            }
        "
        x-on:input.debounce.200ms="markDirty()"
        x-on:change="markDirty()"
        x-bind:class="{ 'template-builder-page--patient-view': patientView || questionsReadOnly }"
    >
        <div class="template-builder-toolbar tpl-forms-header">
            <div class="template-builder-toolbar__lead">
                <a
                    href="{{ $this->cancelUrl() }}"
                    class="template-builder-back"
                    wire:navigate
                >
                    <x-heroicon-o-arrow-left class="template-builder-back__icon" aria-hidden="true" />
                    <span>Back to templates</span>
                </a>
                <span
                    class="builder-save-status"
                    x-cloak
                    x-show="saveStatus !== 'idle'"
                    x-bind:class="'builder-save-status--' + saveStatus"
                    x-text="statusLabel()"
                    role="status"
                    aria-live="polite"
                ></span>
            </div>
            <div class="template-builder-toolbar__actions tpl-forms-header__actions">
                @unless ($questionsReadOnly)
                    <label class="builder-view-toggle" title="Preview fields as patients see them">
                        <input
                            type="checkbox"
                            class="builder-view-toggle__input"
                            x-model="patientView"
                            autocomplete="off"
                        >
                        <span class="builder-view-toggle__track" aria-hidden="true"></span>
                        <span class="builder-view-toggle__label">Patient view</span>
                    </label>
                    <button
                        type="button"
                        class="create-template-btn tpl-forms-header__save"
                        x-bind:disabled="saveSubmitting || discardSubmitting"
                        x-on:click="saveTemplate()"
                    >
                        <x-loading.busy-button
                            alpine-busy="saveSubmitting"
                            :idle-label="$this->isEditing() ? 'Save changes' : 'Save template'"
                            busy-label="Saving…"
                        />
                    </button>
                @endunless
            </div>
        </div>

        @if ($showBuilderTabs)
            <nav class="tpl-builder-tabs" aria-label="Template sections">
                <button
                    type="button"
                    class="tpl-builder-tabs__tab"
                    wire:click="setBuilderTab('questions')"
                    @if ($this->builderTab === 'questions') aria-current="page" @endif
                >
                    Questions
                </button>
                <button
                    type="button"
                    class="tpl-builder-tabs__tab tpl-builder-tabs__tab--disabled"
                    disabled
                    aria-disabled="true"
                    title="Responses are not available yet"
                >
                    Responses
                </button>
            </nav>
        @endif

        @if (! $showBuilderTabs || $this->builderTab === 'questions')
        <div class="tpl-forms-stage">
            <div class="tpl-forms-canvas">
                {{-- Title / description card --}}
                <div class="tpl-forms-card tpl-forms-card--title">
                    <div class="tpl-forms-card__accent" aria-hidden="true"></div>
                    <div class="tpl-forms-card__body">
                        @if ($questionsReadOnly)
                            <h1 class="tpl-forms-title-static">{{ $this->newTemplate_name !== '' ? $this->newTemplate_name : 'Untitled template' }}</h1>
                            @if (filled($this->newTemplate_desc))
                                <p class="tpl-forms-desc-static">{{ $this->newTemplate_desc }}</p>
                            @endif
                            <div class="tpl-forms-details-meta">
                                @if ($this->newTemplate_appliesToCase)
                                    <span class="tpl-forms-details-chip">Case</span>
                                @endif
                                @if ($this->newTemplate_appliesToSession)
                                    <span class="tpl-forms-details-chip">Session</span>
                                @endif
                                <span class="tpl-forms-details-chip tpl-forms-details-chip--muted">System template</span>
                            </div>
                        @else
                        <div class="builder-field tpl-forms-title-field">
                            <label class="sr-only" for="template-name">Template name</label>
                            <input
                                id="template-name"
                                type="text"
                                wire:model.blur="newTemplate_name"
                                x-name-capitalize
                                required
                                minlength="1"
                                maxlength="255"
                                placeholder="Untitled template"
                                class="tpl-forms-title-input @error('newTemplate_name') is-invalid @enderror"
                            >
                            @error('newTemplate_name')
                                <p class="builder-field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="builder-field tpl-forms-desc-field">
                            <label class="sr-only" for="template-description">Description</label>
                            <textarea
                                id="template-description"
                                rows="2"
                                wire:model.blur="newTemplate_desc"
                                maxlength="5000"
                                placeholder="Form description"
                                class="tpl-forms-desc-input @error('newTemplate_desc') is-invalid @enderror"
                            ></textarea>
                            @error('newTemplate_desc')
                                <p class="builder-field-error">{{ $message }}</p>
                            @enderror
                        </div>

                        <button
                            type="button"
                            class="tpl-forms-settings-toggle"
                            x-on:click="settingsOpen = !settingsOpen"
                            x-bind:aria-expanded="settingsOpen.toString()"
                        >
                            <span>Settings</span>
                            <x-heroicon-o-chevron-down
                                class="tpl-forms-settings-toggle__icon size-4"
                                x-bind:class="{ 'tpl-forms-settings-toggle__icon--open': settingsOpen }"
                                aria-hidden="true"
                            />
                        </button>
                        <div
                            class="tpl-forms-settings"
                            x-show="settingsOpen"
                            x-cloak
                        >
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
                                    <p class="builder-field-error">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                        @endif
                    </div>
                </div>

                @if ($this->fieldsAreLocked())
                    <div class="builder-summary-note builder-summary-note--spaced">
                        {{ $this->lockedFieldsMessage() }}
                    </div>
                @endif

                @error('newTemplate_fields')
                    <p class="builder-field-error builder-field-error--spaced">{{ $message }}</p>
                @enderror

                {{-- Question cards --}}
                <div
                    class="tpl-forms-questions"
                    role="list"
                    aria-label="Questions"
                    data-tpl-sortable
                    x-init="if (!questionsReadOnly) window.theralinkBindTemplateQuestionsSortable?.($el, (keys, draggedKey) => persistQuestionOrder(keys, draggedKey))"
                >
                    @forelse ($this->newTemplate_fields as $index => $field)
                        @php
                            $fieldType = TemplateFieldType::tryFrom((string) ($field['type'] ?? ''));
                            $locked = $this->fieldContentIsLocked($field);
                            $isSection = $fieldType === TemplateFieldType::Section;
                            $bearsOptions = $fieldType?->bearsOptions() ?? false;
                            $bearsScale = $fieldType?->bearsScaleConfig() ?? false;
                            $fieldKey = $this->fieldWireKey($index);
                        @endphp
                        <article
                            wire:key="{{ $fieldKey }}"
                            data-field-key="{{ $fieldKey }}"
                            class="tpl-forms-card tpl-forms-q"
                            role="listitem"
                            x-bind:class="{ 'is-active': activeIndex === {{ $index }} && !patientView }"
                            x-on:click="if (!patientView) activeIndex = {{ $index }}"
                        >
                            <div
                                class="tpl-forms-q__handle"
                                title="Drag to reorder"
                                x-show="!patientView"
                            >
                                <span class="tpl-forms-q__handle-dots" aria-hidden="true"></span>
                                <span class="sr-only">Drag to reorder</span>
                            </div>

                            <div class="tpl-forms-q__main">
                                <div class="tpl-forms-q__top" x-show="!patientView">
                                    <div class="builder-field tpl-forms-q__title-wrap">
                                        <label class="sr-only" for="field-label-{{ $index }}">Question title</label>
                                        <input
                                            id="field-label-{{ $index }}"
                                            type="text"
                                            wire:model.blur="newTemplate_fields.{{ $index }}.label"
                                            @disabled($locked)
                                            placeholder="{{ $isSection ? 'Section title' : 'Untitled question' }}"
                                            class="tpl-forms-q__title-input @error('newTemplate_fields.'.$index.'.label') is-invalid @enderror"
                                        >
                                        @error('newTemplate_fields.'.$index.'.label')
                                            <p class="builder-field-error">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    @unless ($isSection)
                                        <div class="tpl-forms-q__type">
                                            <label class="sr-only" for="field-type-{{ $index }}">Question type</label>
                                            @if ($fieldType === TemplateFieldType::Grid)
                                                <span class="tpl-forms-q__type-static">{{ $fieldType->builderMenuLabel() }}</span>
                                            @else
                                                <select
                                                    id="field-type-{{ $index }}"
                                                    wire:model.live="newTemplate_fields.{{ $index }}.type"
                                                    @disabled($locked)
                                                    class="tpl-forms-q__type-select @error('newTemplate_fields.'.$index.'.type') is-invalid @enderror"
                                                >
                                                    @foreach (TemplateFieldType::creatable() as $optionType)
                                                        @continue($optionType === TemplateFieldType::Section)
                                                        <option value="{{ $optionType->value }}">{{ $optionType->builderMenuLabel() }}</option>
                                                    @endforeach
                                                </select>
                                                @error('newTemplate_fields.'.$index.'.type')
                                                    <p class="builder-field-error">{{ $message }}</p>
                                                @enderror
                                            @endif
                                        </div>
                                    @endunless
                                </div>

                                {{-- Compact title in patient view when not focusing edit chrome --}}
                                <p class="tpl-forms-q__patient-title" x-show="patientView" x-cloak>
                                    {{ ($field['label'] ?? '') !== '' ? $field['label'] : 'Untitled question' }}
                                    @if (! empty($field['required']))
                                        <span class="tpl-forms-required-star" aria-hidden="true">*</span>
                                    @endif
                                </p>

                                <div class="tpl-forms-q__body">
                                    @if ($isSection)
                                        <p class="tpl-forms-q__hint">Section divider — patients see this as a heading.</p>
                                    @elseif ($bearsOptions)
                                        <ul class="tpl-forms-options" x-show="!patientView">
                                            @foreach (($field['options'] ?? ['']) as $optionIndex => $option)
                                                <li class="tpl-forms-options__row" wire:key="{{ $this->fieldWireKey($index) }}-opt-{{ $optionIndex }}">
                                                    <span
                                                        @class([
                                                            'tpl-forms-options__bullet',
                                                            'tpl-forms-options__bullet--check' => $fieldType === TemplateFieldType::Multiselect,
                                                        ])
                                                        aria-hidden="true"
                                                    ></span>
                                                    <input
                                                        type="text"
                                                        wire:model.blur="newTemplate_fields.{{ $index }}.options.{{ $optionIndex }}"
                                                        @disabled($locked)
                                                        placeholder="Option {{ $optionIndex + 1 }}"
                                                        class="tpl-forms-options__input"
                                                    >
                                                    @unless ($locked)
                                                        <button
                                                            type="button"
                                                            class="tpl-forms-icon-btn"
                                                            title="Remove option"
                                                            x-on:click.stop="$wire.removeFieldOption({{ $index }}, {{ $optionIndex }}).then(() => markDirty())"
                                                            @disabled(count($field['options'] ?? []) <= 1)
                                                        >
                                                            <x-heroicon-o-x-mark class="size-4" />
                                                            <span class="sr-only">Remove option</span>
                                                        </button>
                                                    @endunless
                                                </li>
                                            @endforeach
                                        </ul>
                                        @unless ($locked)
                                            <button
                                                type="button"
                                                class="tpl-forms-add-option"
                                                x-show="!patientView"
                                                x-on:click.stop="$wire.addFieldOption({{ $index }}).then(() => markDirty())"
                                            >
                                                Add option
                                            </button>
                                        @endunless
                                        @error('newTemplate_fields.'.$index.'.options')
                                            <p class="builder-field-error">{{ $message }}</p>
                                        @enderror
                                        <div class="tpl-forms-patient-control" x-show="patientView" x-cloak>
                                            @if ($fieldType === TemplateFieldType::Multiselect)
                                                @foreach (($field['options'] ?? []) as $opt)
                                                    <label class="tpl-forms-patient-choice">
                                                        <input type="checkbox" disabled>
                                                        <span>{{ $opt !== '' ? $opt : 'Option' }}</span>
                                                    </label>
                                                @endforeach
                                            @else
                                                <select disabled class="tpl-forms-patient-select">
                                                    <option>Choose…</option>
                                                    @foreach (($field['options'] ?? []) as $opt)
                                                        <option>{{ $opt !== '' ? $opt : 'Option' }}</option>
                                                    @endforeach
                                                </select>
                                            @endif
                                        </div>
                                    @elseif ($bearsScale)
                                        @php
                                            $scaleMin = (int) ($field['scale_min'] ?? 0);
                                            $scaleMax = (int) ($field['scale_max'] ?? 10);
                                            $scaleStep = max(1, (int) ($field['scale_step'] ?? 1));
                                            if ($scaleMax < $scaleMin) {
                                                $scaleMax = $scaleMin;
                                            }
                                            $scaleTicks = [];
                                            for ($tick = $scaleMin; $tick <= $scaleMax && count($scaleTicks) < 11; $tick += $scaleStep) {
                                                $scaleTicks[] = $tick;
                                            }
                                            $scaleHasMore = ($scaleMin + ($scaleStep * 10)) < $scaleMax;
                                        @endphp
                                        <div class="tpl-forms-scale">
                                            <div class="tpl-forms-scale__controls" x-show="!patientView">
                                                <label class="tpl-forms-scale__field">
                                                    <span>From</span>
                                                    <input
                                                        type="number"
                                                        wire:model.blur="newTemplate_fields.{{ $index }}.scale_min"
                                                        min="{{ \App\Domains\Templates\Support\TemplateAnswerValidator::SCALE_VALUE_MIN }}"
                                                        max="{{ \App\Domains\Templates\Support\TemplateAnswerValidator::SCALE_VALUE_MAX }}"
                                                        @disabled($locked)
                                                    >
                                                </label>
                                                <label class="tpl-forms-scale__field">
                                                    <span>To</span>
                                                    <input
                                                        type="number"
                                                        wire:model.blur="newTemplate_fields.{{ $index }}.scale_max"
                                                        min="{{ \App\Domains\Templates\Support\TemplateAnswerValidator::SCALE_VALUE_MIN }}"
                                                        max="{{ \App\Domains\Templates\Support\TemplateAnswerValidator::SCALE_VALUE_MAX }}"
                                                        @disabled($locked)
                                                    >
                                                </label>
                                                <label class="tpl-forms-scale__field">
                                                    <span>Step</span>
                                                    <input
                                                        type="number"
                                                        wire:model.blur="newTemplate_fields.{{ $index }}.scale_step"
                                                        min="{{ \App\Domains\Templates\Support\TemplateAnswerValidator::SCALE_STEP_MIN }}"
                                                        max="{{ \App\Domains\Templates\Support\TemplateAnswerValidator::SCALE_STEP_MAX }}"
                                                        @disabled($locked)
                                                    >
                                                </label>
                                            </div>
                                            <div class="tpl-forms-scale__track" role="presentation">
                                                @foreach ($scaleTicks as $tick)
                                                    <div class="tpl-forms-scale__tick">
                                                        <span class="tpl-forms-scale__value">{{ $tick }}</span>
                                                        <span class="tpl-forms-scale__dot" aria-hidden="true"></span>
                                                    </div>
                                                @endforeach
                                            </div>
                                            @if ($scaleHasMore)
                                                <p class="tpl-forms-scale__more">Showing the first 11 points. Patients will still use {{ $scaleMin }}–{{ $scaleMax }}.</p>
                                            @endif
                                        </div>
                                    @elseif ($fieldType === TemplateFieldType::Boolean)
                                        <div class="tpl-forms-patient-control">
                                            <label class="tpl-forms-patient-choice"><input type="radio" disabled name="yn-{{ $index }}"><span>Yes</span></label>
                                            <label class="tpl-forms-patient-choice"><input type="radio" disabled name="yn-{{ $index }}"><span>No</span></label>
                                        </div>
                                    @elseif ($fieldType === TemplateFieldType::Textarea)
                                        <div class="tpl-forms-patient-control tpl-forms-underline tpl-forms-underline--long" aria-hidden="true"></div>
                                    @elseif ($fieldType === TemplateFieldType::Date)
                                        <div class="tpl-forms-patient-control">
                                            <input type="date" disabled class="tpl-forms-patient-select">
                                        </div>
                                    @elseif ($fieldType === TemplateFieldType::Number)
                                        <div class="tpl-forms-patient-control tpl-forms-underline" aria-hidden="true"></div>
                                    @elseif ($fieldType === TemplateFieldType::Grid)
                                        @php
                                            $gridRows = is_array($field['grid_rows'] ?? null) ? $field['grid_rows'] : [];
                                            $gridColumns = is_array($field['grid_columns'] ?? null) ? $field['grid_columns'] : [];
                                            $gridInput = is_array($field['grid_input'] ?? null) ? $field['grid_input'] : [];
                                            $gridSuffix = isset($gridInput['suffix']) ? (string) $gridInput['suffix'] : '';
                                            $gridMin = $gridInput['min'] ?? 0;
                                            $gridMax = $gridInput['max'] ?? 100;
                                        @endphp
                                        <div class="tpl-forms-grid tpl-fillout-grid-wrap">
                                            <table class="tpl-fillout-grid-table">
                                                <thead>
                                                    <tr>
                                                        <th></th>
                                                        @foreach ($gridColumns as $column)
                                                            <th>{{ $column['label'] ?? '' }}</th>
                                                        @endforeach
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($gridRows as $gridRow)
                                                        <tr>
                                                            <td>{{ $gridRow['label'] ?? '' }}</td>
                                                            @foreach ($gridColumns as $column)
                                                                <td data-label="{{ $column['label'] ?? '' }}">
                                                                    <input
                                                                        type="number"
                                                                        class="tpl-fillout-grid-input"
                                                                        min="{{ $gridMin }}"
                                                                        max="{{ $gridMax }}"
                                                                        placeholder="{{ $gridSuffix }}"
                                                                        disabled
                                                                    >
                                                                </td>
                                                            @endforeach
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @else
                                        <div class="tpl-forms-patient-control tpl-forms-underline" aria-hidden="true"></div>
                                    @endif
                                </div>

                                <div class="tpl-forms-q__footer" x-show="activeIndex === {{ $index }} && !patientView" x-cloak>
                                    <div class="tpl-forms-q__footer-actions">
                                        <button
                                            type="button"
                                            class="tpl-forms-icon-btn"
                                            title="Duplicate"
                                            x-on:click.stop="duplicateActive({{ $index }})"
                                        >
                                            <x-heroicon-o-document-duplicate class="size-5" />
                                            <span class="sr-only">Duplicate</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="tpl-forms-icon-btn"
                                            title="Delete"
                                            x-on:click.stop="$wire.confirmRemoveField({{ $index }})"
                                        >
                                            <x-heroicon-o-trash class="size-5" />
                                            <span class="sr-only">Delete</span>
                                        </button>
                                    </div>
                                    @unless ($isSection)
                                        <label class="tpl-forms-required">
                                            <span>Required</span>
                                            <input
                                                type="checkbox"
                                                wire:model.live="newTemplate_fields.{{ $index }}.required"
                                                @disabled($locked)
                                            >
                                        </label>
                                    @endunless
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="tpl-forms-empty">
                            <x-ui.empty-state
                                title="No questions yet"
                                description="{{ $questionsReadOnly ? 'This template has no questions.' : 'Add a short answer, paragraph, or other question type to start building this template.' }}"
                            >
                                @unless ($questionsReadOnly)
                                    <x-slot:actions>
                                        <button type="button" class="create-template-btn" x-on:click="addQuestion(null)">
                                            Add question
                                        </button>
                                    </x-slot:actions>
                                @endunless
                            </x-ui.empty-state>
                            @unless ($questionsReadOnly)
                                <div class="tpl-forms-empty__types">
                                    @foreach (TemplateFieldType::creatable() as $chipType)
                                        <button
                                            type="button"
                                            class="tpl-forms-type-chip"
                                            x-on:click="addQuestion({{ json_encode($chipType->value) }})"
                                        >
                                            {{ $chipType->builderMenuLabel() }}
                                        </button>
                                    @endforeach
                                </div>
                            @endunless
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Floating add toolbar --}}
            @unless ($questionsReadOnly)
                <aside class="tpl-forms-fab" aria-label="Add content" x-show="!patientView" x-cloak>
                    <button
                        type="button"
                        class="tpl-forms-fab__btn"
                        title="Add question"
                        x-on:click="addAfterActive()"
                    >
                        <x-heroicon-o-plus class="size-5" />
                        <span class="sr-only">Add question</span>
                    </button>
                    <button
                        type="button"
                        class="tpl-forms-fab__btn"
                        title="Add section"
                        x-on:click="addQuestion({{ json_encode(TemplateFieldType::Section->value) }})"
                    >
                        <x-heroicon-o-bars-3 class="size-5" />
                        <span class="sr-only">Add section</span>
                    </button>
                </aside>
            @endunless
        </div>

        @unless ($questionsReadOnly)
        <div class="builder-footer tpl-forms-footer">
            <div class="builder-footer-copy">
                <span x-show="saveStatus === 'idle'">Discard clears unsaved edits. Save keeps your template on this page.</span>
                <span x-show="saveStatus === 'dirty'" x-cloak>You have unsaved edits on this page.</span>
                <span x-show="saveStatus === 'saving'" x-cloak>Saving your template…</span>
                <span x-show="saveStatus === 'saved'" x-cloak>All changes are saved.</span>
                <span x-show="saveStatus === 'error'" x-cloak>Fix the highlighted fields, then try again.</span>
            </div>
            <div class="builder-footer-actions">
                <button
                    type="button"
                    class="secondary-btn"
                    x-bind:disabled="saveSubmitting || discardSubmitting"
                    x-on:click="discardChanges()"
                >
                    <x-loading.busy-button
                        alpine-busy="discardSubmitting"
                        idle-label="Cancel"
                        busy-label="Discarding…"
                    />
                </button>
                <button
                    type="button"
                    class="create-template-btn"
                    x-bind:disabled="saveSubmitting || discardSubmitting"
                    x-on:click="saveTemplate()"
                >
                    <x-loading.busy-button
                        alpine-busy="saveSubmitting"
                        :idle-label="$this->isEditing() ? 'Save changes' : 'Save template'"
                        busy-label="Saving…"
                    />
                </button>
            </div>
        </div>
        @endunless
        @endif

        @if ($showBuilderTabs && $this->builderTab === 'responses')
            @include('filament.physio.templates.partials.template-responses-panel')
        @endif

        @unless ($questionsReadOnly)
        <x-confirm-modal
            title="Delete question?"
            subtitle="Removing a question that already has answers archives it so history is kept."
            alpine-show="$wire.showRemoveFieldModal"
            lock-when="removeSubmitting"
            dialog-id="physio-remove-template-field-modal"
        >
            <p class="tm-confirm-text">Remove this question from the template?</p>
            <p class="tm-confirm-name tm-confirm-name--block" title="{{ $this->pendingRemoveFieldLabel() }}">
                {{ $this->pendingRemoveFieldLabel() }}
            </p>

            <x-slot:footer>
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="removeSubmitting"
                    x-on:click="$wire.closeRemoveFieldModal()"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--danger"
                    x-bind:disabled="removeSubmitting"
                    x-on:click="
                        removeSubmitting = true;
                        $wire.performRemoveField().then(() => {
                            markDirty();
                            if (activeIndex !== null && activeIndex >= ($wire.newTemplate_fields || []).length) {
                                activeIndex = ($wire.newTemplate_fields || []).length > 0
                                    ? ($wire.newTemplate_fields || []).length - 1
                                    : null;
                            }
                        }).finally(() => { removeSubmitting = false; })
                    "
                >
                    <x-loading.busy-button alpine-busy="removeSubmitting" idle-label="Delete question" busy-label="Deleting…" />
                </button>
            </x-slot:footer>
        </x-confirm-modal>
        @endunless

        @include('filament.physio.templates.partials.template-survey-preview-modal')
    </div>
</x-filament::page>
