@php
    use App\Domains\Templates\Enums\TemplateFieldType;
    use App\Domains\Templates\Services\TemplateService;
    use App\Domains\Templates\Support\TemplateAnswerValidator;

    $questionsReadOnly = $this->questionsReadOnly;
    $showBuilderTabs = $this->isEditing();
    $emptyFieldRow = app(TemplateService::class)->emptyBuilderFieldRow();
    $seedFields = $this->newTemplate_fields;
    $lockedFieldIds = $this->designerLockedFieldIds();
    $creatableTypeOptions = collect(TemplateFieldType::creatable())
        ->reject(static fn (TemplateFieldType $type): bool => $type === TemplateFieldType::Section)
        ->map(static fn (TemplateFieldType $type): array => [
            'value' => $type->value,
            'label' => $type->builderMenuLabel(),
        ])
        ->values()
        ->all();
    $typeChipOptions = collect(TemplateFieldType::creatable())
        ->map(static fn (TemplateFieldType $type): array => [
            'value' => $type->value,
            'label' => $type->builderMenuLabel(),
        ])
        ->values()
        ->all();
    $optionBearingTypes = TemplateFieldType::optionBearingValues();
    $scaleType = TemplateFieldType::Scale->value;
    $sectionType = TemplateFieldType::Section->value;
    $gridType = TemplateFieldType::Grid->value;
    $booleanType = TemplateFieldType::Boolean->value;
    $textareaType = TemplateFieldType::Textarea->value;
    $dateType = TemplateFieldType::Date->value;
    $numberType = TemplateFieldType::Number->value;
    $multiselectType = TemplateFieldType::Multiselect->value;
    $scaleValueMin = TemplateAnswerValidator::SCALE_VALUE_MIN;
    $scaleValueMax = TemplateAnswerValidator::SCALE_VALUE_MAX;
    $scaleStepMin = TemplateAnswerValidator::SCALE_STEP_MIN;
    $scaleStepMax = TemplateAnswerValidator::SCALE_STEP_MAX;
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
            previewModalOpen: false,
            previewFillSubmitting: false,
            patientView: {{ $questionsReadOnly ? 'true' : 'false' }},
            settingsOpen: false,
            questionsReadOnly: {{ $questionsReadOnly ? 'true' : 'false' }},
            activeIndex: {{ count($seedFields) > 0 ? 0 : 'null' }},
            saveStatus: 'idle',
            savedTimer: null,
            fields: @js($seedFields),
            lockedFieldIds: @js($lockedFieldIds),
            emptyFieldRow: @js($emptyFieldRow),
            creatableTypeOptions: @js($creatableTypeOptions),
            typeChipOptions: @js($typeChipOptions),
            optionBearingTypes: @js($optionBearingTypes),
            scaleType: @js($scaleType),
            sectionType: @js($sectionType),
            gridType: @js($gridType),
            booleanType: @js($booleanType),
            textareaType: @js($textareaType),
            dateType: @js($dateType),
            numberType: @js($numberType),
            multiselectType: @js($multiselectType),
            scaleValueMin: {{ $scaleValueMin }},
            scaleValueMax: {{ $scaleValueMax }},
            scaleStepMin: {{ $scaleStepMin }},
            scaleStepMax: {{ $scaleStepMax }},
            fieldErrors: {},
            fieldsBagError: '',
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
            newUid() {
                if (window.crypto?.getRandomValues) {
                    const bytes = new Uint8Array(8);
                    window.crypto.getRandomValues(bytes);
                    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
                }
                return 'f' + Date.now().toString(16) + Math.random().toString(16).slice(2, 10);
            },
            cloneDeep(value) {
                // Alpine wraps x-data values in Proxies; structuredClone cannot clone those.
                return JSON.parse(JSON.stringify(value));
            },
            fieldKey(field) {
                if (field?.id) return 'field-id-' + field.id;
                if (!field.uid) field.uid = this.newUid();
                return 'field-uid-' + field.uid;
            },
            isLocked(field) {
                const id = field?.id;
                if (id === null || id === undefined) return false;
                return this.lockedFieldIds.includes(Number(id));
            },
            bearsOptions(type) {
                return this.optionBearingTypes.includes(type);
            },
            bearsScale(type) {
                return type === this.scaleType;
            },
            isSection(type) {
                return type === this.sectionType;
            },
            reconcileType(field) {
                const type = field.type;
                if (type === this.sectionType) {
                    field.required = false;
                    field.options = [];
                    return;
                }
                if (this.bearsOptions(type)) {
                    if (!Array.isArray(field.options) || field.options.length === 0) {
                        field.options = [''];
                    }
                    return;
                }
                if (this.bearsScale(type)) {
                    field.options = [];
                    field.scale_min = Number(field.scale_min ?? 0);
                    field.scale_max = Number(field.scale_max ?? 10);
                    field.scale_step = Math.max(1, Number(field.scale_step ?? 1));
                    return;
                }
                field.options = [];
            },
            makeField(type) {
                const row = this.cloneDeep(this.emptyFieldRow);
                row.uid = this.newUid();
                row.id = null;
                if (type) row.type = type;
                this.reconcileType(row);
                return row;
            },
            clearFieldErrors() {
                this.fieldErrors = {};
                this.fieldsBagError = '';
            },
            applyServerErrors(errors) {
                this.fieldErrors = {};
                this.fieldsBagError = '';
                if (!errors || typeof errors !== 'object') return;
                Object.entries(errors).forEach(([key, messages]) => {
                    const msg = Array.isArray(messages) ? (messages[0] || '') : String(messages || '');
                    if (key === 'newTemplate_fields') {
                        this.fieldsBagError = msg;
                        return;
                    }
                    const match = key.match(/^newTemplate_fields\.(\d+)\.(.+)$/);
                    if (!match) return;
                    const index = match[1];
                    const attr = match[2];
                    if (!this.fieldErrors[index]) this.fieldErrors[index] = {};
                    this.fieldErrors[index][attr] = msg;
                });
            },
            fieldError(index, attr) {
                return this.fieldErrors?.[index]?.[attr] || '';
            },
            applySnapshot(snapshot) {
                if (!snapshot) return;
                if (Array.isArray(snapshot.fields)) {
                    this.fields = this.cloneDeep(snapshot.fields);
                }
                if (Array.isArray(snapshot.lockedFieldIds)) {
                    this.lockedFieldIds = snapshot.lockedFieldIds.map(Number);
                }
                this.activeIndex = this.fields.length > 0 ? 0 : null;
            },
            saveTemplate() {
                if (this.questionsReadOnly) return;
                if (this.saveSubmitting || this.discardSubmitting) return;
                this.saveSubmitting = true;
                this.saveStatus = 'saving';
                this.clearFieldErrors();
                if (this.savedTimer) {
                    clearTimeout(this.savedTimer);
                    this.savedTimer = null;
                }
                $wire.saveTemplateFromClient(this.fields).then((result) => {
                    if (!result || !result.ok) {
                        this.applyServerErrors(result?.errors || {});
                        this.saveStatus = 'error';
                        return;
                    }
                    this.applySnapshot(result);
                    this.clearFieldErrors();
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
                this.clearFieldErrors();
                $wire.discardUnsavedChanges().then((result) => {
                    this.applySnapshot(result);
                }).finally(() => {
                    this.discardSubmitting = false;
                });
            },
            openPreview() {
                if (this.saveSubmitting || this.discardSubmitting || this.previewFillSubmitting) return;
                $wire.previewTemplateFromClient(this.fields).then(() => {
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
                const row = this.makeField(type || null);
                this.fields.push(row);
                this.markDirty();
                this.activeIndex = this.fields.length - 1;
                this.patientView = false;
            },
            addAfterActive() {
                if (this.questionsReadOnly) return;
                if (this.activeIndex === null || this.activeIndex === undefined) {
                    this.addQuestion(null);
                    return;
                }
                const row = this.makeField(null);
                this.fields.splice(this.activeIndex + 1, 0, row);
                this.markDirty();
                this.activeIndex = this.activeIndex + 1;
                this.patientView = false;
            },
            duplicateActive(index) {
                if (this.questionsReadOnly) return;
                const source = this.fields[index];
                if (!source) return;
                const clone = this.cloneDeep(source);
                clone.id = null;
                clone.uid = this.newUid();
                const label = String(clone.label || '').trim();
                clone.label = label !== '' ? label + ' (copy)' : '';
                this.fields.splice(index + 1, 0, clone);
                this.markDirty();
                this.activeIndex = index + 1;
            },
            removeField(index) {
                if (this.questionsReadOnly) return;
                if (!this.fields[index]) return;
                this.fields.splice(index, 1);
                this.markDirty();
                if (this.fields.length === 0) {
                    this.activeIndex = null;
                    return;
                }
                if (this.activeIndex === null || this.activeIndex === undefined) return;
                if (this.activeIndex >= this.fields.length) {
                    this.activeIndex = this.fields.length - 1;
                } else if (this.activeIndex > index) {
                    this.activeIndex = this.activeIndex - 1;
                }
            },
            addOption(index) {
                if (this.questionsReadOnly) return;
                const field = this.fields[index];
                if (!field || this.isLocked(field)) return;
                if (!Array.isArray(field.options)) field.options = [];
                field.options.push('');
                this.markDirty();
            },
            removeOption(index, optionIndex) {
                if (this.questionsReadOnly) return;
                const field = this.fields[index];
                if (!field || this.isLocked(field)) return;
                if (!Array.isArray(field.options) || field.options.length <= 1) return;
                field.options.splice(optionIndex, 1);
                this.markDirty();
            },
            onTypeChange(index) {
                const field = this.fields[index];
                if (!field || this.isLocked(field)) return;
                this.reconcileType(field);
                this.markDirty();
            },
            persistQuestionOrder(keys, draggedKey) {
                if (this.questionsReadOnly || this.patientView) return;
                if (!Array.isArray(keys) || keys.length === 0) return;
                const keyed = {};
                this.fields.forEach((field) => {
                    keyed[this.fieldKey(field)] = field;
                });
                const reordered = [];
                keys.forEach((key) => {
                    if (keyed[key]) {
                        reordered.push(keyed[key]);
                        delete keyed[key];
                    }
                });
                Object.values(keyed).forEach((field) => reordered.push(field));
                this.fields = reordered;
                this.markDirty();
                const idx = keys.indexOf(draggedKey);
                if (idx >= 0) this.activeIndex = idx;
            },
            scaleTicks(field) {
                let min = Number(field.scale_min ?? 0);
                let max = Number(field.scale_max ?? 10);
                const step = Math.max(1, Number(field.scale_step ?? 1));
                if (max < min) max = min;
                const ticks = [];
                for (let tick = min; tick <= max && ticks.length < 11; tick += step) {
                    ticks.push(tick);
                }
                return ticks;
            },
            scaleHasMore(field) {
                const min = Number(field.scale_min ?? 0);
                const max = Number(field.scale_max ?? 10);
                const step = Math.max(1, Number(field.scale_step ?? 1));
                return (min + (step * 10)) < max;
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
                            x-bind:class="{ 'is-active': activeIndex === index && !patientView }"
                            x-on:click="if (!patientView) activeIndex = index"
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
                                            x-bind:class="{ 'is-invalid': fieldError(index, 'label') }"
                                        >
                                        <p
                                            class="builder-field-error"
                                            x-cloak
                                            x-show="fieldError(index, 'label')"
                                            x-text="fieldError(index, 'label')"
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
                                            x-bind:class="{ 'is-invalid': fieldError(index, 'type') }"
                                        >
                                            <template x-for="opt in creatableTypeOptions" :key="opt.value">
                                                <option x-bind:value="opt.value" x-text="opt.label"></option>
                                            </template>
                                        </select>
                                        <p
                                            class="builder-field-error"
                                            x-cloak
                                            x-show="fieldError(index, 'type')"
                                            x-text="fieldError(index, 'type')"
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
                                                x-show="fieldError(index, 'options')"
                                                x-text="fieldError(index, 'options')"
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

                                <div class="tpl-forms-q__footer" x-show="activeIndex === index && !patientView" x-cloak>
                                    <div class="tpl-forms-q__footer-actions">
                                        <button
                                            type="button"
                                            class="tpl-forms-icon-btn"
                                            title="Duplicate"
                                            x-on:click.stop="duplicateActive(index)"
                                        >
                                            <x-heroicon-o-document-duplicate class="size-5" />
                                            <span class="sr-only">Duplicate</span>
                                        </button>
                                        <button
                                            type="button"
                                            class="tpl-forms-icon-btn"
                                            title="Delete"
                                            x-on:click.stop="removeField(index)"
                                        >
                                            <x-heroicon-o-trash class="size-5" />
                                            <span class="sr-only">Delete</span>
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

                    <div class="tpl-forms-empty" x-show="fields.length === 0" x-cloak>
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
                        x-on:click="addQuestion(sectionType)"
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

        @include('filament.physio.templates.partials.template-survey-preview-modal')
    </div>
</x-filament::page>
