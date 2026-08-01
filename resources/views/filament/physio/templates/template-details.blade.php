@php
    use App\Domains\Templates\Enums\TemplateFieldType;
    use App\Domains\Templates\Services\FormEntryService;

    /** @var \App\Domains\Templates\Models\Template|null $template */
    $template = $this->loadedTemplate;
    $fields = $template?->fields ?? collect();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
    @endpush

    <div class="templates-page template-details-page">
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        <header class="templates-page__header">
            <div>
                <h1 class="templates-page__title">{{ $template?->name ?? 'Template details' }}</h1>
                <p class="templates-page__subtitle">View template structure, questions, and usage.</p>
            </div>
            <div class="templates-page__header-actions">
                @if ($this->canEdit())
                    <a href="{{ $this->editUrl() }}" class="template-details-edit-btn" wire:navigate="false">Edit</a>
                @endif
                <a href="{{ $this->previewUrl() }}" class="template-details-secondary-btn" wire:navigate="false">Preview</a>
            </div>
        </header>

        <section class="physio-section-card" aria-labelledby="template-details-overview-heading">
            <div class="physio-section-card__head">
                <h2 id="template-details-overview-heading" class="physio-section-card__title">Overview</h2>
                <p class="physio-section-card__subtitle">Summary and usage for this reusable form.</p>
            </div>

            <p class="template-details-description">{{ $template?->desc ?? 'No description provided.' }}</p>

            <dl class="template-details-meta">
                <div class="template-details-meta-row">
                    <dt>Owner</dt>
                    <dd>{{ $this->ownerLabel() }}</dd>
                </div>
                <div class="template-details-meta-row">
                    <dt>Applies to</dt>
                    <dd>{{ $this->appliesToLabel() }}</dd>
                </div>
                <div class="template-details-meta-row">
                    <dt>Status</dt>
                    <dd class="template-details-status-cell">
                        <span class="template-details-status-badge {{ $template?->isActive() ? 'template-details-status-badge--active' : 'template-details-status-badge--inactive' }}">
                            {{ $template?->isActive() ? 'Active' : 'Inactive' }}
                        </span>
                        @if ($this->canToggleTemplateActive())
                            <button type="button" class="template-details-status-toggle" wire:click="toggleTemplateActive">
                                {{ $template?->isActive() ? 'Deactivate' : 'Activate' }}
                            </button>
                        @endif
                    </dd>
                </div>
                <div class="template-details-meta-row">
                    <dt>Questions</dt>
                    <dd>{{ $fields->count() }}</dd>
                </div>
                <div class="template-details-meta-row">
                    <dt>Last updated</dt>
                    <dd>{{ $template?->updated_at?->format('M j, Y') ?? '—' }}</dd>
                </div>
            </dl>
        </section>

        <section class="physio-section-card" aria-labelledby="template-details-questions-heading">
            <div class="physio-section-card__head">
                <h2 id="template-details-questions-heading" class="physio-section-card__title">Questions</h2>
                <p class="physio-section-card__subtitle">{{ $fields->count() }} questions shown below.</p>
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
                            <div class="template-details-question-head">
                                <span class="template-details-question-order">Q{{ $loop->iteration }}</span>
                                <div class="template-details-question-copy">
                                    <p class="template-details-question-title">
                                        {{ $field->label }}
                                        @if ($field->required)
                                            <span class="required-indicator">*</span>
                                        @endif
                                    </p>
                                    <span class="{{ $badgeClass }}">{{ $fieldType?->label() ?? $field->type }}</span>
                                </div>
                            </div>

                            @if ($options !== [])
                                <ul class="template-details-options" aria-label="Answer options for {{ $field->label }}">
                                    @foreach ($options as $option)
                                        <li>{{ $option }}</li>
                                    @endforeach
                                </ul>
                            @endif

                            @if ($scale !== null)
                                <p class="template-details-description template-details-description--spaced">
                                    Scale: {{ $scale['min'] }} to {{ $scale['max'] }} in steps of {{ $scale['step'] }}.
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        <section class="physio-section-card" aria-labelledby="template-details-case-usage-heading">
            <div class="physio-section-card__head">
                <h2 id="template-details-case-usage-heading" class="physio-section-card__title">Case usage</h2>
                <p class="physio-section-card__subtitle">Cases where this template is assigned, and whether it's active for that case.</p>
            </div>

            @if ($this->caseUsages->isEmpty())
                <div class="template-details-empty">
                    <p class="template-details-empty-title">Not used on any case yet</p>
                    <p class="template-details-empty-copy">Assign this template from a patient's case to see it listed here.</p>
                </div>
            @else
                <ul class="template-details-case-usage-list">
                    @foreach ($this->caseUsages as $entry)
                        <li class="template-details-case-usage-row" wire:key="case-usage-{{ $entry->id }}">
                            <div class="template-details-case-usage-main">
                                <p class="template-details-case-usage-title">{{ $this->caseUsageLabel($entry) }}</p>
                                <p class="template-details-case-usage-meta">{{ $this->caseUsageFillLabel($entry) }}</p>
                            </div>
                            <div class="template-details-case-usage-actions">
                                <span class="template-details-status-badge {{ $entry->isActive() ? 'template-details-status-badge--active' : 'template-details-status-badge--inactive' }}">
                                    {{ $this->caseUsageStatusLabel($entry) }}
                                </span>
                                <button type="button" class="template-details-status-toggle" wire:click="toggleCaseUsageActive({{ $entry->id }})">
                                    {{ $entry->isActive() ? 'Deactivate' : 'Activate' }}
                                </button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-filament::page>
