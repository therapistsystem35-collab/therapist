<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
    @endpush

    <div class="templates-page template-builder-page">
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        <header class="templates-page__header">
            <div>
                <h1 class="templates-page__title">Create template</h1>
                <p class="templates-page__subtitle">Build questions and structure for a reusable patient form.</p>
            </div>
            <div class="templates-page__header-actions">
                <a href="{{ $this->previewUrl() }}" class="template-details-secondary-btn" wire:navigate="false">Preview</a>
            </div>
        </header>

        <div class="builder-layout">
            <div class="builder-main">
                <div class="template-card builder-card">
                    <div class="builder-card-header">
                        <div>
                            <p class="templates-eyebrow">Template Details</p>
                            <h2 class="template-title">Pain Assessment</h2>
                        </div>
                    </div>
                    <div class="builder-form-grid">
                        <div class="builder-field">
                            <label for="template-name">Template Name</label>
                            <input id="template-name" type="text" value="Pain Assessment">
                        </div>
                        <div class="builder-field full-width">
                            <label for="template-description">Template Description</label>
                            <textarea id="template-description" rows="3">Focused template for tracking pain location, intensity, and triggers.</textarea>
                        </div>
                    </div>
                </div>

                <div class="template-card builder-card">
                    <div class="builder-card-header">
                        <div>
                            <p class="templates-eyebrow">Questions</p>
                            <h2 class="template-title">Questions Builder</h2>
                        </div>
                        <button type="button" class="add-question-btn" id="open-question-selector">
                            + Add Question
                        </button>
                    </div>

                    <div id="questions-builder-list" class="questions-builder-list"></div>
                </div>
            </div>

            <aside class="builder-sidebar">
                <div class="template-card builder-sidebar-card">
                    <div class="builder-card-header">
                        <div>
                            <p class="templates-eyebrow">Add Questions</p>
                            <h2 class="template-title">Question Library</h2>
                        </div>
                    </div>
                    <p class="builder-sidebar-copy">Choose a type to add it to this template. Categories help keep the builder organized.</p>
                    <button type="button" class="create-template-btn full-width" id="open-question-selector-sidebar">
                        Open Question Selector
                    </button>
                </div>

                <div class="template-card builder-sidebar-card">
                    <div class="builder-card-header">
                        <div>
                            <p class="templates-eyebrow">Progress</p>
                            <h2 class="template-title">Template Summary</h2>
                        </div>
                    </div>
                    <div class="template-meta builder-summary-meta">
                        <span id="summary-total-questions">3 questions total</span>
                        <span id="summary-required-questions">2 required</span>
                        <span>Last updated today</span>
                    </div>
                    <div class="builder-summary-note">
                        Preview the template before saving to check question order and wording.
                    </div>
                </div>
            </aside>
        </div>

        <div class="question-selector-backdrop" id="question-selector-backdrop" hidden>
            <div class="question-selector-modal">
                <div class="builder-card-header">
                    <div>
                        <p class="templates-eyebrow">Question Types</p>
                        <h2 class="template-title">Add Question</h2>
                    </div>
                    <button type="button" class="secondary-btn" id="close-question-selector">Close</button>
                </div>

                <div class="question-type-category">
                    <h3>Text</h3>
                    <div class="question-type-list">
                        <button type="button" class="question-type-btn" data-question-type="short_text">Short Text</button>
                        <button type="button" class="question-type-btn" data-question-type="paragraph">Paragraph</button>
                        <button type="button" class="question-type-btn" data-question-type="email">Email</button>
                    </div>
                </div>

                <div class="question-type-category">
                    <h3>Choice</h3>
                    <div class="question-type-list">
                        <button type="button" class="question-type-btn" data-question-type="multiple_choice">Multiple Choice</button>
                        <button type="button" class="question-type-btn" data-question-type="checkbox">Checkbox</button>
                        <button type="button" class="question-type-btn" data-question-type="dropdown">Dropdown Select</button>
                    </div>
                </div>

                <div class="question-type-category">
                    <h3>Special</h3>
                    <div class="question-type-list">
                        <button type="button" class="question-type-btn" data-question-type="pain_scale">Pain Scale (1-10)</button>
                        <button type="button" class="question-type-btn" data-question-type="date">Date</button>
                        <button type="button" class="question-type-btn" data-question-type="file_upload">File Upload</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="builder-footer">
            <div class="builder-footer-copy">
                Review the layout, preview the flow, then save when you are ready.
            </div>
            <div class="builder-footer-actions">
                <button type="button" class="secondary-btn">Cancel</button>
                <button type="button" class="secondary-btn" data-nav-url="{{ $this->previewUrl() }}">Preview Template</button>
                <button type="button" class="create-template-btn">Save Template</button>
            </div>
        </div>

        <script data-navigate-once src="{{ asset('js/filament/filament/edit-template.js') }}?v={{ @filemtime(public_path('js/filament/filament/edit-template.js')) }}"></script>
    </div>
</x-filament::page>

