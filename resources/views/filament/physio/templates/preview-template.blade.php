@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    $fields = $this->previewFields();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Patient/template-fillout.css') }}" rel="stylesheet">
    @endpush

    <div class="templates-page template-preview-page">
        <x-ui.breadcrumb :items="$this->getPageBreadcrumbItems()" truncate />

        <header class="templates-page__header">
            <div>
                <h1 class="templates-page__title">Preview template</h1>
                <p class="templates-page__subtitle">See how patients will experience this form before publishing.</p>
            </div>
        </header>

        <section class="physio-section-card template-preview-card" aria-labelledby="template-preview-form-heading">
            <div class="physio-section-card__head">
                <h2 id="template-preview-form-heading" class="physio-section-card__title">{{ $this->templateName() }}</h2>
                <p class="physio-section-card__subtitle">{{ $this->templateDescription() }}</p>
            </div>

            <div class="template-preview">
                @if ($fields->isEmpty())
                    <div class="template-details-empty">
                        <p class="template-details-empty-title">No questions to preview yet</p>
                        <p class="template-details-empty-copy">Add at least one question in the builder to preview this template.</p>
                    </div>
                @else
                    @foreach ($fields as $index => $field)
                        @php
                            $fieldType = TemplateFieldType::tryFrom((string) ($field->type ?? ''));
                            $options = $fieldType?->bearsOptions() ? $this->previewOptionsForField($field) : [];
                            $scaleConfig = $fieldType?->bearsScaleConfig() ? ($this->previewScaleForField($field) ?? ['min' => 0, 'max' => 10, 'step' => 1]) : null;
                            $gridConfig = $fieldType?->bearsGridConfig() ? $this->previewGridForField($field) : null;
                        @endphp

                        @include('filament.physio.templates.partials.template-field-render', [
                            'field' => $field,
                            'mode' => 'preview',
                            'fieldKey' => 'preview-'.$index,
                            'wireKey' => 'preview-field-'.$index,
                            'options' => $options,
                            'scaleConfig' => $scaleConfig,
                            'gridConfig' => $gridConfig,
                        ])
                    @endforeach
                @endif

                <div class="template-preview-footer">
                    <p class="template-preview-note">Submit is disabled in preview mode.</p>
                    <div class="template-preview-footer-actions">
                        <a href="{{ $this->backUrl() }}" class="template-details-secondary-btn" wire:navigate="false">{{ $this->backLabel() }}</a>
                        <button type="button" class="template-preview-submit" disabled>Submit form</button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</x-filament::page>
