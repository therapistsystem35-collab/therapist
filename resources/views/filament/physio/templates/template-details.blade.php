@php
    use App\Domains\Templates\Enums\TemplateFieldType;
    use App\Domains\Templates\Services\FormEntryService;

    /** @var \App\Domains\Templates\Models\Template|null $template */
    $template = $this->loadedTemplate;
    $fields = $template?->fields ?? collect();
    $isDraft = $this->isDraftPreview();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}" rel="stylesheet">
    @endpush

    <div
        class="templates-page template-details-page"
        @unless ($isDraft)
            x-data="{
                activeTab: 'preview',
                deleteModalOpen: false,
                deleteSubmitting: false,
                openDeleteModal() {
                    if (this.deleteSubmitting) return;
                    this.deleteModalOpen = true;
                },
                closeDeleteModal() {
                    if (this.deleteSubmitting) return;
                    this.deleteModalOpen = false;
                },
                async confirmDeleteTemplate() {
                    if (this.deleteSubmitting) return;
                    this.deleteSubmitting = true;
                    try {
                        await $wire.deleteTemplate();
                    } finally {
                        this.deleteSubmitting = false;
                    }
                },
            }"
            x-effect="document.body.style.overflow = deleteModalOpen ? 'hidden' : ''"
        @endunless
    >
        <div class="template-details-toolbar">
            <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate class="template-details-toolbar__crumb" />
            <div class="template-details-toolbar__actions">
                @if ($isDraft)
                    <a href="{{ $this->backUrl() }}" class="template-details-secondary-btn" wire:navigate="false">{{ $this->backLabel() }}</a>
                @else
                    @if ($this->canDelete())
                        <button
                            type="button"
                            class="template-details-delete-btn"
                            x-on:click="openDeleteModal()"
                        >
                            Delete
                        </button>
                    @endif
                    @if ($this->canEdit())
                        <a href="{{ $this->editUrl() }}" class="template-details-edit-btn" wire:navigate="false">Edit</a>
                    @endif
                @endif
            </div>
        </div>

        @if ($isDraft)
            @include('filament.physio.templates.partials.template-preview-body')
        @else
            <section class="physio-section-card" aria-label="Overview">
                <div class="template-details-overview-groups">
                    <div class="template-details-overview-group">
                        <p class="template-details-overview-group__title">Details</p>
                        <dl class="template-details-overview-dl">
                            <div class="template-details-overview-dl__row">
                                <dt>Owner</dt>
                                <dd>{{ $this->ownerLabel() }}</dd>
                            </div>
                            <div class="template-details-overview-dl__row">
                                <dt>Applies to</dt>
                                <dd>{{ $this->appliesToLabel() }}</dd>
                            </div>
                            <div class="template-details-overview-dl__row">
                                <dt>Status</dt>
                                <dd class="template-details-status-cell">
                                    <span class="template-details-status-badge {{ $this->isActiveForTherapist() ? 'template-details-status-badge--active' : 'template-details-status-badge--inactive' }}">
                                        {{ $this->isActiveForTherapist() ? 'Active' : 'Inactive' }}
                                    </span>
                                    @if ($this->canToggleTemplateActive())
                                        <button type="button" class="template-details-status-toggle" wire:click="toggleTemplateActive">
                                            {{ $this->isActiveForTherapist() ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </div>

                    <div class="template-details-overview-group">
                        <p class="template-details-overview-group__title">Usage</p>
                        <dl class="template-details-overview-dl">
                            <div class="template-details-overview-dl__row">
                                <dt>Questions</dt>
                                <dd>{{ $fields->count() }}</dd>
                            </div>
                            <div class="template-details-overview-dl__row">
                                <dt>Times used</dt>
                                <dd>{{ $this->caseUsages->count() }}</dd>
                            </div>
                            <div class="template-details-overview-dl__row">
                                <dt>Last updated</dt>
                                <dd>{{ $template?->updated_at?->format('M j, Y') ?? '—' }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </section>

            <nav class="td-tabs" role="tablist" aria-label="Template view sections">
                <button
                    type="button"
                    role="tab"
                    class="td-tab"
                    id="td-tab-preview"
                    x-bind:class="{ 'td-tab--active': activeTab === 'preview' }"
                    x-bind:aria-selected="(activeTab === 'preview').toString()"
                    aria-controls="td-panel-preview"
                    x-on:click="activeTab = 'preview'"
                >
                    Preview
                </button>
                <button
                    type="button"
                    role="tab"
                    class="td-tab"
                    id="td-tab-details"
                    x-bind:class="{ 'td-tab--active': activeTab === 'details' }"
                    x-bind:aria-selected="(activeTab === 'details').toString()"
                    aria-controls="td-panel-details"
                    x-on:click="activeTab = 'details'"
                >
                    Questions
                </button>
            </nav>

            <div
                id="td-panel-preview"
                role="tabpanel"
                class="td-tab-panel"
                aria-labelledby="td-tab-preview"
                x-show="activeTab === 'preview'"
            >
                @include('filament.physio.templates.partials.template-preview-body')
            </div>

            <div
                id="td-panel-details"
                role="tabpanel"
                class="td-tab-panel"
                aria-labelledby="td-tab-details"
                x-show="activeTab === 'details'"
                x-cloak
            >
                <section class="physio-section-card template-details-questions-card" aria-labelledby="template-details-questions-heading">
                    <div class="template-details-questions-head">
                        <h2 id="template-details-questions-heading" class="template-details-questions-title">Questions</h2>
                        <span class="template-details-questions-count">{{ $fields->count() }}</span>
                    </div>

                    @if ($fields->isEmpty())
                        <div class="template-details-empty">
                            <p class="template-details-empty-title">No questions yet</p>
                            <p class="template-details-empty-copy">This template does not have any active questions configured.</p>
                        </div>
                    @else
                        <ol class="template-details-questions-list">
                            @foreach ($fields as $field)
                                @php
                                    $fieldType = TemplateFieldType::tryFrom((string) $field->type);
                                    $badgeClass = 'template-details-type-badge';

                                    if (in_array((string) $field->type, [TemplateFieldType::Text->value, TemplateFieldType::Textarea->value, TemplateFieldType::Number->value, TemplateFieldType::Date->value], true)) {
                                        $badgeClass .= ' template-details-type-badge--text';
                                    } elseif (in_array((string) $field->type, [TemplateFieldType::Scale->value, TemplateFieldType::Boolean->value, TemplateFieldType::Section->value], true)) {
                                        $badgeClass .= ' template-details-type-badge--special';
                                    }

                                    $options = $fieldType?->bearsOptions()
                                        ? app(FormEntryService::class)->normalizeSelectOptions($field)
                                        : [];
                                    $scale = $fieldType?->bearsScaleConfig()
                                        ? app(FormEntryService::class)->normalizeScaleConfig($field)
                                        : null;
                                @endphp
                                <li class="template-details-question">
                                    <div class="template-details-question-row">
                                        <span class="template-details-question-order" aria-hidden="true">{{ $loop->iteration }}</span>
                                        <div class="template-details-question-main">
                                            <p class="template-details-question-title">
                                                {{ $field->label }}
                                                @if ($field->required)
                                                    <span class="required-indicator" title="Required">*</span>
                                                @endif
                                            </p>

                                            @if ($options !== [])
                                                <ul class="template-details-options" aria-label="Answer options for {{ $field->label }}">
                                                    @foreach ($options as $option)
                                                        <li>{{ $option }}</li>
                                                    @endforeach
                                                </ul>
                                            @endif

                                            @if ($scale !== null)
                                                <p class="template-details-question-meta">
                                                    {{ $scale['min'] }}–{{ $scale['max'] }} · step {{ $scale['step'] }}
                                                </p>
                                            @endif
                                        </div>
                                        <span class="{{ $badgeClass }}">{{ $fieldType?->label() ?? $field->type }}</span>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
            </div>
        @endif

        @unless ($isDraft)
            @if ($this->canDelete())
                <x-confirm-modal
                    title="Delete template?"
                    subtitle="This action cannot be undone."
                    alpine-show="deleteModalOpen"
                    lock-when="deleteSubmitting"
                    dialog-id="physio-delete-template-modal"
                >
                    <p class="tm-confirm-text">
                        Permanently remove
                        <strong class="tm-confirm-name">{{ $template?->name ?? 'this template' }}</strong>
                        from your library?
                    </p>
                    <p class="tm-confirm-hint">
                        Deletion is only available when this template has no filled patient entries yet.
                    </p>

                    <x-slot:footer>
                        <button
                            type="button"
                            class="tm-btn tm-btn--cancel"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="closeDeleteModal()"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            class="tm-btn tm-btn--danger"
                            x-bind:disabled="deleteSubmitting"
                            x-on:click="confirmDeleteTemplate()"
                        >
                            <x-loading.busy-button alpine-busy="deleteSubmitting" idle-label="Delete template" busy-label="Deleting…" />
                        </button>
                    </x-slot:footer>
                </x-confirm-modal>
            @endif
        @endunless
    </div>
</x-filament::page>
