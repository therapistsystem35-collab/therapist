@php
    $questionsReadOnly = $this->questionsReadOnly;
    $showBuilderTabs = $this->isEditing();
    $isUnsavedTemplate = $this->templateId === null;
    $showSaveDraft = $isUnsavedTemplate;
    $showPublish = $isUnsavedTemplate || $this->templateStatus === 'draft';
    $showReturnToDraft = ! $isUnsavedTemplate && $this->templateStatus === 'published';
    $showSavePublished = $showReturnToDraft;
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
        $templateBuilderJs = public_path('js/filament/physio/template-builder.js');
        $templateResponsesChartsJs = public_path('js/filament/physio/template-responses-charts.js');
        $templateBuilderJsVer = is_file($templateBuilderJs) ? (string) filemtime($templateBuilderJs) : (string) time();
        $questionsSortableJsVer = is_file($questionsSortableJs) ? (string) filemtime($questionsSortableJs) : (string) time();
        $templateResponsesChartsJsVer = is_file($templateResponsesChartsJs) ? (string) filemtime($templateResponsesChartsJs) : (string) time();
    @endphp
    @if (file_exists($surveyPreviewJs))
        <script src="{{ asset('js/filament/physio/template-survey-preview.js') }}?v={{ filemtime($surveyPreviewJs) }}" nonce="{{ $cspNonce ?? '' }}"></script>
    @else
        @vite(['resources/js/filament/physio/template-survey-preview.js'])
    @endif
    {{-- @assets: Livewire SPA waits for these before activating the page (avoids templateBuilderDraft race). --}}
    @assets
        @if ($showBuilderTabs)
            <x-chart-js-script defer :dataAttributes="['tpl-responses-chartjs' => '1']" />
        @endif
        @if (is_file($templateBuilderJs))
            <script
                src="{{ asset('js/filament/physio/template-builder.js') }}?v={{ $templateBuilderJsVer }}"
                data-navigate-once
                nonce="{{ $cspNonce ?? '' }}"
            ></script>
        @endif
        @if (is_file($questionsSortableJs))
            <script
                src="{{ asset('js/filament/physio/template-questions-sortable.js') }}?v={{ $questionsSortableJsVer }}"
                data-navigate-once
                nonce="{{ $cspNonce ?? '' }}"
            ></script>
        @endif
        @if ($showBuilderTabs && is_file($templateResponsesChartsJs))
            <script
                src="{{ asset('js/filament/physio/template-responses-charts.js') }}?v={{ $templateResponsesChartsJsVer }}"
                data-navigate-once
                nonce="{{ $cspNonce ?? '' }}"
            ></script>
        @endif
    @endassets

    <div
        class="templates-page template-builder-page"
        x-data="templateBuilderDraft(@js($this->builderAlpineConfig()))"
        x-on:keydown.window="
            if (questionsReadOnly) return;
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                saveTemplate(templateStatus === 'published' ? 'published' : 'draft');
            }
        "
        x-on:input.debounce.200ms="markDirty()"
        x-on:change="markDirty()"
        x-bind:class="{
            'template-builder-page--patient-view': patientView || questionsReadOnly,
            'is-docked-footer': $wire.builderTab !== 'responses',
        }"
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
                <span @class([
                    'template-badge',
                    'template-badge--draft' => $this->templateStatus === 'draft',
                    'template-badge--published' => $this->templateStatus === 'published',
                ])>{{ $this->publicationLabel() }}</span>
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
                    @if ($showSaveDraft)
                        <button
                            type="button"
                            class="tpl-forms-secondary-btn"
                            x-bind:disabled="saveSubmitting || discardSubmitting"
                            x-on:click="saveTemplate('draft')"
                        >
                            <x-loading.busy-button
                                alpine-busy="saveSubmitting && saveIntent === 'draft'"
                                idle-label="Save draft"
                                busy-label="Saving…"
                            />
                        </button>
                    @endif
                    @if ($showReturnToDraft)
                        <button
                            type="button"
                            class="tpl-forms-secondary-btn"
                            x-bind:disabled="saveSubmitting || discardSubmitting || !canSaveDraft"
                            x-bind:title="canSaveDraft ? 'Take this template off the assign list' : 'This template has filled answers. Deactivate it from the library instead of returning it to draft.'"
                            x-on:click="saveTemplate('draft')"
                        >
                            <x-loading.busy-button
                                alpine-busy="saveSubmitting && saveIntent === 'draft'"
                                idle-label="Return to draft"
                                busy-label="Returning…"
                            />
                        </button>
                    @endif
                    @if ($showSavePublished)
                        <button
                            type="button"
                            class="create-template-btn tpl-forms-header__save"
                            x-bind:disabled="saveSubmitting || discardSubmitting"
                            x-on:click="saveTemplate('published')"
                        >
                            <x-loading.busy-button
                                alpine-busy="saveSubmitting && saveIntent === 'published'"
                                idle-label="Save changes"
                                busy-label="Saving…"
                            />
                        </button>
                    @endif
                    @if ($showPublish)
                        <button
                            type="button"
                            class="create-template-btn tpl-forms-header__save"
                            x-bind:disabled="saveSubmitting || discardSubmitting"
                            x-on:click="saveTemplate('published')"
                        >
                            <x-loading.busy-button
                                alpine-busy="saveSubmitting && saveIntent === 'published'"
                                idle-label="Publish"
                                busy-label="Publishing…"
                            />
                        </button>
                    @endif
                @endunless
            </div>
        </div>

        @if ($showBuilderTabs)
            <nav class="tpl-builder-tabs" aria-label="Template sections" x-ref="builderTabs">
                <span class="tpl-builder-tabs__marker" x-ref="builderTabMarker" aria-hidden="true"></span>
                <button
                    type="button"
                    class="tpl-builder-tabs__tab"
                    x-on:click="openBuilderSection('questions')"
                    x-bind:aria-current="activeBuilderSection() === 'questions' ? 'page' : false"
                >
                    Questions
                </button>
                <button
                    type="button"
                    class="tpl-builder-tabs__tab"
                    x-on:click="openBuilderSection('responses')"
                    x-bind:aria-current="activeBuilderSection() === 'responses' ? 'page' : false"
                >
                    Responses
                </button>
                @unless ($questionsReadOnly)
                    <button
                        type="button"
                        class="tpl-builder-tabs__tab"
                        x-on:click="openBuilderSection('deactivated')"
                        x-bind:aria-current="activeBuilderSection() === 'deactivated' ? 'page' : false"
                    >
                        Deactivated
                        <span
                            class="tpl-builder-tabs__count"
                            x-show="deactivatedCount() > 0"
                            x-cloak
                            x-text="deactivatedCount()"
                        ></span>
                    </button>
                @endunless
            </nav>
        @endif

        <div
            class="tpl-builder-pane"
            @if ($showBuilderTabs)
                x-show="activeBuilderSection() !== 'responses'"
                x-transition:enter="tpl-x-enter"
                x-transition:enter-start="tpl-x-enter-start"
                x-transition:enter-end="tpl-x-enter-end"
                x-transition:leave="tpl-x-leave"
                x-transition:leave-start="tpl-x-leave-start"
                x-transition:leave-end="tpl-x-leave-end"
            @endif
        >
        <div
            class="tpl-forms-stage"
            x-show="formPane === 'questions'"
            x-transition:enter="tpl-x-enter"
            x-transition:enter-start="tpl-x-enter-start"
            x-transition:enter-end="tpl-x-enter-end"
            x-transition:leave="tpl-x-leave"
            x-transition:leave-start="tpl-x-leave-start"
            x-transition:leave-end="tpl-x-leave-end"
        >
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
                            <label class="template-applies-toggle">
                                <input type="checkbox" wire:model.live="newTemplate_allowsRepeat">
                                <svg class="template-applies-toggle__icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.25 7.312a1 1 0 0 1-1.42 0L3.29 9.224a1 1 0 1 1 1.42-1.408l4.04 4.073 6.54-6.593a1 1 0 0 1 1.414-.006Z" clip-rule="evenodd" />
                                </svg>
                                <span>Allow repeat assignment</span>
                            </label>
                        </div>
                        @endif
                    </div>
                </div>

                @if ($this->fieldsAreLocked())
                    <div class="builder-summary-note builder-summary-note--spaced">
                        {{ $this->lockedFieldsMessage() }}
                    </div>
                @endif

                <p
                    class="builder-field-error builder-field-error--spaced"
                    x-cloak
                    x-show="fieldsBagError"
                    x-text="fieldsBagError"
                ></p>

                {{-- Question cards (Alpine draft island) --}}
                <div
                    class="tpl-forms-questions"
                    role="list"
                    aria-label="Questions"
                    data-tpl-sortable
                    wire:ignore
                    x-init="if (!questionsReadOnly) window.theralinkBindTemplateQuestionsSortable?.($el, (keys, draggedKey) => persistQuestionOrder(keys, draggedKey))"
                >
                    <template x-for="(field, index) in fields" :key="fieldKey(field)">
                        <article
                            x-bind:data-field-key="fieldKey(field)"
                            class="tpl-forms-card tpl-forms-q"
                            role="listitem"
                            x-show="!isArchived(field)"
                            x-bind:class="{ 'is-active': isSelected(field), 'is-invalid': field._errors }"
                            x-on:click="selectField(field)"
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
                                        <label class="sr-only" x-bind:for="'field-label-' + index">Question title</label>
                                        <input
                                            x-bind:id="'field-label-' + index"
                                            type="text"
                                            x-model="field.label"
                                            x-bind:disabled="isLocked(field)"
                                            x-bind:placeholder="isSection(field.type) ? 'Section title' : 'Untitled question'"
                                            class="tpl-forms-q__title-input"
                                            x-bind:class="{ 'is-invalid': field._errors && field._errors.label }"
                                        >
                                        <p
                                            class="builder-field-error"
                                            x-cloak
                                            x-show="field._errors && field._errors.label"
                                            x-text="field._errors ? field._errors.label : ''"
                                        ></p>
                                    </div>

                                    <div class="tpl-forms-q__type" x-show="!isSection(field.type)">
                                        <label class="sr-only" x-bind:for="'field-type-' + index">Question type</label>
                                        <span
                                            class="tpl-forms-q__type-static"
                                            x-show="field.type === gridType"
                                            x-text="creatableTypeOptions.find((t) => t.value === field.type)?.label || 'Grid'"
                                        ></span>
                                        <select
                                            x-bind:id="'field-type-' + index"
                                            x-show="field.type !== gridType"
                                            x-model="field.type"
                                            x-on:change="onTypeChange(index)"
                                            x-bind:disabled="isLocked(field)"
                                            class="tpl-forms-q__type-select"
                                            x-bind:class="{ 'is-invalid': field._errors && field._errors.type }"
                                        >
                                            <template x-for="opt in creatableTypeOptions" :key="opt.value">
                                                <option x-bind:value="opt.value" x-text="opt.label"></option>
                                            </template>
                                        </select>
                                        <p
                                            class="builder-field-error"
                                            x-cloak
                                            x-show="field._errors && field._errors.type"
                                            x-text="field._errors ? field._errors.type : ''"
                                        ></p>
                                    </div>
                                </div>

                                <p class="tpl-forms-q__patient-title" x-show="patientView" x-cloak>
                                    <span x-text="(field.label || '') !== '' ? field.label : 'Untitled question'"></span>
                                    <span class="tpl-forms-required-star" aria-hidden="true" x-show="field.required">*</span>
                                </p>

                                <div class="tpl-forms-q__body">
                                    <p class="tpl-forms-q__hint" x-show="isSection(field.type)">
                                        Section divider — patients see this as a heading.
                                    </p>

                                    <template x-if="bearsOptions(field.type)">
                                        <div>
                                            <ul class="tpl-forms-options" x-show="!patientView">
                                                <template x-for="(option, optionIndex) in (field.options || [''])" :key="fieldKey(field) + '-opt-' + optionIndex">
                                                    <li class="tpl-forms-options__row">
                                                        <span
                                                            class="tpl-forms-options__bullet"
                                                            x-bind:class="{ 'tpl-forms-options__bullet--check': field.type === multiselectType }"
                                                            aria-hidden="true"
                                                        ></span>
                                                        <input
                                                            type="text"
                                                            x-model="field.options[optionIndex]"
                                                            x-bind:disabled="isLocked(field)"
                                                            x-bind:placeholder="'Option ' + (optionIndex + 1)"
                                                            class="tpl-forms-options__input"
                                                        >
                                                        <button
                                                            type="button"
                                                            class="tpl-forms-icon-btn"
                                                            title="Remove option"
                                                            x-show="!isLocked(field)"
                                                            x-on:click.stop="removeOption(index, optionIndex)"
                                                            x-bind:disabled="(field.options || []).length <= 1"
                                                        >
                                                            <x-heroicon-o-x-mark class="size-4" />
                                                            <span class="sr-only">Remove option</span>
                                                        </button>
                                                    </li>
                                                </template>
                                            </ul>
                                            <button
                                                type="button"
                                                class="tpl-forms-add-option"
                                                x-show="!patientView && !isLocked(field)"
                                                x-on:click.stop="addOption(index)"
                                            >
                                                Add option
                                            </button>
                                            <p
                                                class="builder-field-error"
                                                x-cloak
                                                x-show="field._errors && field._errors.options"
                                                x-text="field._errors ? field._errors.options : ''"
                                            ></p>
                                            <div class="tpl-forms-patient-control" x-show="patientView" x-cloak>
                                                <template x-if="field.type === multiselectType">
                                                    <div>
                                                        <template x-for="(opt, oi) in (field.options || [])" :key="'pv-ms-' + index + '-' + oi">
                                                            <label class="tpl-forms-patient-choice">
                                                                <input type="checkbox" disabled>
                                                                <span x-text="opt !== '' ? opt : 'Option'"></span>
                                                            </label>
                                                        </template>
                                                    </div>
                                                </template>
                                                <template x-if="field.type !== multiselectType">
                                                    <select disabled class="tpl-forms-patient-select">
                                                        <option>Choose…</option>
                                                        <template x-for="(opt, oi) in (field.options || [])" :key="'pv-sel-' + index + '-' + oi">
                                                            <option x-text="opt !== '' ? opt : 'Option'"></option>
                                                        </template>
                                                    </select>
                                                </template>
                                            </div>
                                        </div>
                                    </template>

                                    <template x-if="bearsScale(field.type)">
                                        <div class="tpl-forms-scale">
                                            <div class="tpl-forms-scale__controls" x-show="!patientView">
                                                <label class="tpl-forms-scale__field">
                                                    <span>From</span>
                                                    <input
                                                        type="number"
                                                        x-model.number="field.scale_min"
                                                        x-bind:min="scaleValueMin"
                                                        x-bind:max="scaleValueMax"
                                                        x-bind:disabled="isLocked(field)"
                                                    >
                                                </label>
                                                <label class="tpl-forms-scale__field">
                                                    <span>To</span>
                                                    <input
                                                        type="number"
                                                        x-model.number="field.scale_max"
                                                        x-bind:min="scaleValueMin"
                                                        x-bind:max="scaleValueMax"
                                                        x-bind:disabled="isLocked(field)"
                                                    >
                                                </label>
                                                <label class="tpl-forms-scale__field">
                                                    <span>Step</span>
                                                    <input
                                                        type="number"
                                                        x-model.number="field.scale_step"
                                                        x-bind:min="scaleStepMin"
                                                        x-bind:max="scaleStepMax"
                                                        x-bind:disabled="isLocked(field)"
                                                    >
                                                </label>
                                            </div>
                                            <div class="tpl-forms-scale__track" role="presentation">
                                                <template x-for="tick in scaleTicks(field)" :key="'tick-' + index + '-' + tick">
                                                    <div class="tpl-forms-scale__tick">
                                                        <span class="tpl-forms-scale__value" x-text="tick"></span>
                                                        <span class="tpl-forms-scale__dot" aria-hidden="true"></span>
                                                    </div>
                                                </template>
                                            </div>
                                            <p
                                                class="tpl-forms-scale__more"
                                                x-show="scaleHasMore(field)"
                                                x-text="'Showing the first 11 points. Patients will still use ' + Number(field.scale_min ?? 0) + '–' + Number(field.scale_max ?? 10) + '.'"
                                            ></p>
                                        </div>
                                    </template>

                                    <div class="tpl-forms-patient-control" x-show="field.type === booleanType">
                                        <label class="tpl-forms-patient-choice">
                                            <input type="radio" disabled x-bind:name="'yn-' + index"><span>Yes</span>
                                        </label>
                                        <label class="tpl-forms-patient-choice">
                                            <input type="radio" disabled x-bind:name="'yn-' + index"><span>No</span>
                                        </label>
                                    </div>
                                    <div
                                        class="tpl-forms-patient-control tpl-forms-underline tpl-forms-underline--long"
                                        aria-hidden="true"
                                        x-show="field.type === textareaType"
                                    ></div>
                                    <div class="tpl-forms-patient-control" x-show="field.type === dateType">
                                        <input type="date" disabled class="tpl-forms-patient-select">
                                    </div>
                                    <div
                                        class="tpl-forms-patient-control tpl-forms-underline"
                                        aria-hidden="true"
                                        x-show="field.type === numberType"
                                    ></div>
                                    <template x-if="field.type === gridType">
                                        <div class="tpl-forms-grid tpl-fillout-grid-wrap">
                                            <table class="tpl-fillout-grid-table">
                                                <thead>
                                                    <tr>
                                                        <th></th>
                                                        <template x-for="(column, ci) in (field.grid_columns || [])" :key="'gc-' + index + '-' + ci">
                                                            <th x-text="column.label || ''"></th>
                                                        </template>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <template x-for="(gridRow, ri) in (field.grid_rows || [])" :key="'gr-' + index + '-' + ri">
                                                        <tr>
                                                            <td x-text="gridRow.label || ''"></td>
                                                            <template x-for="(column, ci) in (field.grid_columns || [])" :key="'gcell-' + index + '-' + ri + '-' + ci">
                                                                <td x-bind:data-label="column.label || ''">
                                                                    <input
                                                                        type="number"
                                                                        class="tpl-fillout-grid-input"
                                                                        x-bind:min="field.grid_input?.min ?? 0"
                                                                        x-bind:max="field.grid_input?.max ?? 100"
                                                                        x-bind:placeholder="field.grid_input?.suffix || ''"
                                                                        disabled
                                                                    >
                                                                </td>
                                                            </template>
                                                        </tr>
                                                    </template>
                                                </tbody>
                                            </table>
                                        </div>
                                    </template>
                                    <div
                                        class="tpl-forms-patient-control tpl-forms-underline"
                                        aria-hidden="true"
                                        x-show="!isSection(field.type) && !bearsOptions(field.type) && !bearsScale(field.type) && field.type !== booleanType && field.type !== textareaType && field.type !== dateType && field.type !== numberType && field.type !== gridType"
                                    ></div>
                                </div>

                                <div class="tpl-forms-q__footer" x-show="isSelected(field)" x-cloak>
                                    <div class="tpl-forms-q__footer-actions">
                                        <button
                                            type="button"
                                            class="tpl-forms-icon-btn"
                                            title="Duplicate"
                                            x-show="canEditOrDelete(field)"
                                            x-on:click.stop="duplicateActive(index)"
                                        >
                                            <x-heroicon-o-document-duplicate class="size-5" />
                                            <span class="sr-only">Duplicate</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="tpl-forms-icon-btn"
                                            title="Delete"
                                            x-show="canEditOrDelete(field)"
                                            x-on:click.stop="removeField(field)"
                                        >
                                            <x-heroicon-o-trash class="size-5" />
                                            <span class="sr-only">Delete</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="tpl-forms-text-btn"
                                            x-show="canDeactivate(field)"
                                            x-on:click.stop="deactivateField(index)"
                                        >
                                            Deactivate
                                        </button>
                                    </div>
                                    <label class="tpl-forms-required" x-show="!isSection(field.type)">
                                        <span>Required</span>
                                        <input
                                            type="checkbox"
                                            x-model="field.required"
                                            x-bind:disabled="isLocked(field)"
                                        >
                                    </label>
                                </div>
                            </div>
                        </article>
                    </template>

                    <div class="tpl-forms-empty" x-show="activeFieldCount() === 0">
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
                                <template x-for="chip in typeChipOptions" :key="'chip-' + chip.value">
                                    <button
                                        type="button"
                                        class="tpl-forms-type-chip"
                                        x-on:click="addQuestion(chip.value)"
                                        x-text="chip.label"
                                    ></button>
                                </template>
                            </div>
                        @endunless
                    </div>
                </div>
            </div>

            {{-- Floating add toolbar --}}
            @unless ($questionsReadOnly)
                <aside class="tpl-forms-fab" aria-label="Add content" x-show="!patientView">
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
                        x-on:click="addQuestion(sectionType)"
                    >
                        <x-heroicon-o-bars-3 class="size-5" />
                        <span class="sr-only">Add section</span>
                    </button>
                </aside>
            @endunless
        </div>

        @if ($showBuilderTabs && ! $questionsReadOnly)
            <div
                class="tpl-forms-stage"
                x-show="formPane === 'deactivated'"
                x-cloak
                x-transition:enter="tpl-x-enter"
                x-transition:enter-start="tpl-x-enter-start"
                x-transition:enter-end="tpl-x-enter-end"
                x-transition:leave="tpl-x-leave"
                x-transition:leave-start="tpl-x-leave-start"
                x-transition:leave-end="tpl-x-leave-end"
            >
                <div class="tpl-forms-canvas">
                    <div class="tpl-forms-empty" x-show="deactivatedCount() === 0">
                        <x-ui.empty-state
                            title="No deactivated questions"
                            description="Questions you deactivate leave the form and show up here. Restore puts one back at the end of the form."
                        />
                    </div>
                    <div class="tpl-deactivated-list" role="list" aria-label="Deactivated questions" wire:ignore x-show="deactivatedCount() > 0" x-cloak>
                        <template x-for="(field, index) in fields" :key="'deactivated-' + fieldKey(field)">
                            <template x-if="isArchived(field)">
                                <article class="tpl-forms-card tpl-deactivated-row" role="listitem">
                                    <div class="tpl-deactivated-row__copy">
                                        <h2 class="tpl-deactivated-row__title" x-text="field.label || 'Untitled question'"></h2>
                                        <p class="tpl-deactivated-row__type" x-text="typeLabel(field.type)"></p>
                                    </div>
                                    <button
                                        type="button"
                                        class="tpl-forms-secondary-btn"
                                        x-on:click="restoreField(index)"
                                    >
                                        Restore
                                    </button>
                                </article>
                            </template>
                        </template>
                    </div>
                </div>
            </div>
        @endif

        @unless ($questionsReadOnly)
        <div class="builder-footer tpl-forms-footer">
            <div class="builder-footer-copy">
                <span x-show="saveStatus === 'idle'">
                    @if ($showReturnToDraft)
                        Save changes keeps this template published. Return to draft takes it off the assign list.
                    @elseif ($showSaveDraft)
                        Save draft keeps this template off assignment. Publish makes it available to assign.
                    @else
                        Publish makes this template available to assign.
                    @endif
                </span>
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
                @if ($showSaveDraft)
                    <button
                        type="button"
                        class="tpl-forms-secondary-btn"
                        x-bind:disabled="saveSubmitting || discardSubmitting"
                        x-on:click="saveTemplate('draft')"
                    >
                        <x-loading.busy-button
                            alpine-busy="saveSubmitting && saveIntent === 'draft'"
                            idle-label="Save draft"
                            busy-label="Saving…"
                        />
                    </button>
                @endif
                @if ($showReturnToDraft)
                    <button
                        type="button"
                        class="tpl-forms-secondary-btn"
                        x-bind:disabled="saveSubmitting || discardSubmitting || !canSaveDraft"
                        x-bind:title="canSaveDraft ? 'Take this template off the assign list' : 'This template has filled answers. Deactivate it from the library instead of returning it to draft.'"
                        x-on:click="saveTemplate('draft')"
                    >
                        <x-loading.busy-button
                            alpine-busy="saveSubmitting && saveIntent === 'draft'"
                            idle-label="Return to draft"
                            busy-label="Returning…"
                        />
                    </button>
                @endif
                @if ($showSavePublished)
                    <button
                        type="button"
                        class="create-template-btn"
                        x-bind:disabled="saveSubmitting || discardSubmitting"
                        x-on:click="saveTemplate('published')"
                    >
                        <x-loading.busy-button
                            alpine-busy="saveSubmitting && saveIntent === 'published'"
                            idle-label="Save changes"
                            busy-label="Saving…"
                        />
                    </button>
                @endif
                @if ($showPublish)
                    <button
                        type="button"
                        class="create-template-btn"
                        x-bind:disabled="saveSubmitting || discardSubmitting"
                        x-on:click="saveTemplate('published')"
                    >
                        <x-loading.busy-button
                            alpine-busy="saveSubmitting && saveIntent === 'published'"
                            idle-label="Publish"
                            busy-label="Publishing…"
                        />
                    </button>
                @endif
            </div>
        </div>
        @endunless
        </div>

        @if ($showBuilderTabs)
            <div
                class="tpl-responses-host"
                x-show="activeBuilderSection() === 'responses'"
                x-cloak
                x-transition:enter="tpl-x-enter"
                x-transition:enter-start="tpl-x-enter-start"
                x-transition:enter-end="tpl-x-enter-end"
                x-transition:leave="tpl-x-leave"
                x-transition:leave-start="tpl-x-leave-start"
                x-transition:leave-end="tpl-x-leave-end"
            >
                @include('filament.physio.templates.partials.template-responses-panel')
            </div>
        @endif

        @include('filament.physio.templates.partials.template-survey-preview-modal')
    </div>
</x-filament::page>
