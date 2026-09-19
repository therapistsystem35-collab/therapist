@php
    use App\Domains\Templates\Enums\TemplateFieldType;
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/templates.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/template-details.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}?v={{ filemtime(public_path('css/filament/Physio/Patient/template-fillout.css')) }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/surveyjs-physio.css') }}?v={{ filemtime(public_path('css/filament/Physio/Pages/surveyjs-physio.css')) }}" rel="stylesheet">
    @endpush

    @php
        $surveyBuilderJs = public_path('js/filament/physio/template-survey-preview.js');
    @endphp
    @if (file_exists($surveyBuilderJs))
        <script src="{{ asset('js/filament/physio/template-survey-preview.js') }}?v={{ filemtime($surveyBuilderJs) }}" nonce="{{ $cspNonce ?? '' }}"></script>
    @else
        @vite(['resources/js/filament/physio/template-survey-preview.js'])
    @endif

    <div
        class="templates-page template-builder-page"
        x-data="{
            saveSubmitting: false,
            discardSubmitting: false,
            saveStatus: 'idle',
            savedTimer: null,
            metaOpen: {{ $this->isEditing() && $this->getErrorBag()->isEmpty() ? 'false' : 'true' }},
            markDirty() {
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
            saveFromSurvey() {
                if (this.saveSubmitting || this.discardSubmitting) return;
                this.saveSubmitting = true;
                this.saveStatus = 'saving';
                if (this.savedTimer) {
                    clearTimeout(this.savedTimer);
                    this.savedTimer = null;
                }
                const json = window.TheraLinkTemplateSurvey?.getDesignerJSON() || {};
                $wire.saveFromSurvey(json).then(() => {
                    this.saveStatus = 'saved';
                    this.savedTimer = setTimeout(() => {
                        if (this.saveStatus === 'saved') this.saveStatus = 'idle';
                    }, 2200);
                }).catch(() => {
                    this.saveStatus = 'error';
                }).finally(() => {
                    this.saveSubmitting = false;
                    if (document.querySelector('.builder-card--meta .builder-field-error')) {
                        this.metaOpen = true;
                        this.saveStatus = 'error';
                    }
                });
            },
            discardChanges() {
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
                });
            },
            init() {
                window.addEventListener('theralink-template-designer-changed', () => this.markDirty());
            },
        }"
        x-on:keydown.window="
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
                saveFromSurvey();
            }
        "
        x-on:input.debounce.200ms="if ($event.target.closest('.builder-card--meta')) markDirty()"
        x-on:change="if ($event.target.closest('.builder-card--meta')) markDirty()"
    >
        <div class="template-builder-toolbar">
            <div class="template-builder-toolbar__lead">
                <a
                    href="{{ $this->cancelUrl() }}"
                    class="template-builder-back"
                    wire:navigate
                >
                    <x-heroicon-o-arrow-left class="template-builder-back__icon" aria-hidden="true" />
                    <span>Back to templates</span>
                </a>
            </div>
            @if ($this->isEditing() && $this->detailsUrl())
                <div class="template-builder-toolbar__actions">
                    <a
                        href="{{ $this->detailsUrl() }}"
                        class="template-details-secondary-btn"
                        wire:navigate="false"
                    >
                        View
                    </a>
                </div>
            @endif
        </div>

        <div class="builder-layout builder-layout--designer">
            <div class="builder-main">
                <div class="template-card builder-card builder-card--meta">
                    <button
                        type="button"
                        class="builder-meta-toggle"
                        x-on:click="metaOpen = !metaOpen"
                        x-bind:aria-expanded="metaOpen.toString()"
                        aria-controls="builder-meta-body"
                    >
                        <span class="templates-eyebrow">Template details</span>
                        <span
                            class="builder-meta-toggle__chevron"
                            x-bind:class="{ 'builder-meta-toggle__chevron--open': metaOpen }"
                            aria-hidden="true"
                        >
                            <x-heroicon-o-chevron-down class="size-4" />
                        </span>
                    </button>
                    <div
                        id="builder-meta-body"
                        class="builder-meta-collapse"
                        x-bind:class="{ 'builder-meta-collapse--open': metaOpen }"
                        x-bind:inert="!metaOpen"
                        role="region"
                        aria-label="Template details"
                    >
                        <div class="builder-meta-collapse__inner">
                            <div class="builder-form-grid builder-form-grid--meta">
                        <div class="builder-field">
                            <label for="template-name">Template Name</label>
                            <input
                                id="template-name"
                                type="text"
                                wire:model.blur="newTemplate_name"
                                x-name-capitalize
                                required
                                minlength="1"
                                maxlength="255"
                                class="@error('newTemplate_name') is-invalid @enderror"
                            >
                            @error('newTemplate_name')
                                <p class="builder-field-error">{{ $message }}</p>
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
                                <p class="builder-field-error">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="builder-field full-width">
                            <label for="template-description">Template Description</label>
                            <textarea
                                id="template-description"
                                rows="2"
                                wire:model.blur="newTemplate_desc"
                                maxlength="5000"
                                class="@error('newTemplate_desc') is-invalid @enderror"
                            ></textarea>
                            @error('newTemplate_desc')
                                <p class="builder-field-error">{{ $message }}</p>
                            @enderror
                        </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="template-card builder-card builder-card--designer">
                    <div class="builder-card-header builder-card-header--compact builder-card-header--designer">
                        <div class="builder-card-header__main">
                            <p class="templates-eyebrow">Questions</p>
                            <h2 class="template-title">Form builder</h2>
                        </div>
                        <div class="builder-card-header__tools">
                            <label class="builder-view-toggle" title="Preview fields as patients see them">
                                <input
                                    type="checkbox"
                                    class="builder-view-toggle__input"
                                    id="tpl-patient-view-toggle"
                                    autocomplete="off"
                                >
                                <span class="builder-view-toggle__track" aria-hidden="true"></span>
                                <span class="builder-view-toggle__label">Patient view</span>
                            </label>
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
                    </div>

                    @if ($this->fieldsAreLocked())
                        <div class="builder-summary-note builder-summary-note--spaced">
                            {{ $this->lockedFieldsMessage() }}
                        </div>
                    @endif

                    <script type="application/json" id="template-survey-designer-schema">@json($this->designerSurveySchema())</script>
                    <script type="application/json" id="template-survey-designer-locked-ids">@json($this->designerLockedFieldIds())</script>

                    <div class="tpl-designer" wire:ignore>
                        <aside class="tpl-designer__toolbox" aria-label="Question types">
                            <p class="tpl-designer__toolbox-label">Add a question</p>
                            @foreach (TemplateFieldType::creatable() as $fieldType)
                                <button
                                    type="button"
                                    class="tpl-designer__tool"
                                    data-toolbox-type="{{ $fieldType->value }}"
                                    draggable="true"
                                >
                                    {{ $fieldType->label() }}
                                </button>
                            @endforeach
                        </aside>

                        <div
                            id="template-survey-designer-canvas"
                            class="tpl-designer__canvas tpl-survey-preview"
                            aria-label="Form canvas"
                        ></div>

                        <aside
                            id="template-survey-designer-props"
                            class="tpl-designer__props"
                            aria-label="Question settings"
                        ></aside>
                    </div>

                    @error('newTemplate_fields')
                        <p class="builder-field-error builder-field-error--spaced">{{ $message }}</p>
                    @enderror
                    @error('newTemplate_fields.0.label')
                        <p class="builder-field-error builder-field-error--spaced">{{ $message }}</p>
                    @enderror
                    @error('newTemplate_fields.0.type')
                        <p class="builder-field-error builder-field-error--spaced">{{ $message }}</p>
                    @enderror
                    @error('newTemplate_fields.0.options')
                        <p class="builder-field-error builder-field-error--spaced">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <div class="builder-footer">
            <div class="builder-footer-copy">
                <span
                    class="builder-save-status builder-save-status--footer"
                    x-cloak
                    x-show="saveStatus !== 'idle'"
                    x-bind:class="'builder-save-status--' + saveStatus"
                    x-text="statusLabel()"
                    role="status"
                    aria-live="polite"
                ></span>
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
                    x-on:click="saveFromSurvey()"
                >
                    <x-loading.busy-button
                        alpine-busy="saveSubmitting"
                        :idle-label="$this->isEditing() ? 'Save Changes' : 'Save Template'"
                        busy-label="Saving…"
                    />
                </button>
            </div>
        </div>
    </div>
</x-filament::page>
