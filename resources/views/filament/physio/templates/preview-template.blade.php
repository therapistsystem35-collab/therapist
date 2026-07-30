@php
    use App\Domains\Templates\Enums\TemplateFieldType;

    $fields = $this->previewFields();
@endphp

<x-filament::page>
    @push('styles')
        <link href="{{ asset('css/filament/Physio/Pages/templates.css') }}" rel="stylesheet">
        <link href="{{ asset('css/filament/Physio/Pages/template-details.css') }}" rel="stylesheet">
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
                    @foreach ($fields as $field)
                        @php
                            $fieldType = TemplateFieldType::tryFrom((string) $field->type);
                            $options = $fieldType?->bearsOptions() ? $this->previewOptionsForField($field) : [];
                            $scale = $fieldType?->bearsScaleConfig() ? $this->previewScaleForField($field) : null;
                        @endphp

                        @if ($fieldType === TemplateFieldType::Section)
                            <div class="field-group">
                                <p class="template-preview-section-label">{{ $field->label }}</p>
                            </div>
                            @continue
                        @endif

                        <div class="field-group">
                            <label>
                                {{ $field->label }}
                                @if ($field->required)
                                    <span class="required-indicator">*</span>
                                @endif
                            </label>

                            @switch($fieldType)
                                @case(TemplateFieldType::Text)
                                    <input type="text" placeholder="Enter a response" disabled>
                                    @break

                                @case(TemplateFieldType::Number)
                                    <input type="number" placeholder="Enter a number" disabled>
                                    @break

                                @case(TemplateFieldType::Textarea)
                                    <textarea rows="4" placeholder="Enter a response" disabled></textarea>
                                    @break

                                @case(TemplateFieldType::Date)
                                    <input type="date" disabled>
                                    @break

                                @case(TemplateFieldType::Boolean)
                                    <div class="choice-group">
                                        <label class="choice-item">
                                            <input type="radio" disabled>
                                            <span>Yes</span>
                                        </label>
                                        <label class="choice-item">
                                            <input type="radio" disabled>
                                            <span>No</span>
                                        </label>
                                    </div>
                                    @break

                                @case(TemplateFieldType::Select)
                                    <select disabled>
                                        <option value="">Select an option</option>
                                        @foreach ($options as $option)
                                            <option>{{ $option }}</option>
                                        @endforeach
                                    </select>
                                    @break

                                @case(TemplateFieldType::Multiselect)
                                    <div class="choice-group checkbox-group">
                                        @foreach ($options as $option)
                                            <label class="choice-item">
                                                <input type="checkbox" disabled>
                                                <span>{{ $option }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @break

                                @case(TemplateFieldType::Scale)
                                    <div class="scale-labels">
                                        <span>{{ $scale['min'] ?? 0 }}</span>
                                        <span>{{ $scale['max'] ?? 10 }}</span>
                                    </div>
                                    <div class="scale-options">
                                        @foreach (range($scale['min'] ?? 0, $scale['max'] ?? 10, $scale['step'] ?? 1) as $level)
                                            <button type="button" disabled>{{ $level }}</button>
                                        @endforeach
                                    </div>
                                    @break

                                @default
                                    <input type="text" placeholder="Unsupported field type" disabled>
                            @endswitch
                        </div>
                    @endforeach
                @endif

                <div class="template-preview-footer">
                    <p class="template-preview-note">Submit is disabled in preview mode.</p>
                    <div class="template-preview-footer-actions">
                        <a href="{{ $this->backUrl() }}" class="template-details-secondary-btn" wire:navigate="false">Back to builder</a>
                        <button type="button" class="template-preview-submit" disabled>Submit form</button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</x-filament::page>
