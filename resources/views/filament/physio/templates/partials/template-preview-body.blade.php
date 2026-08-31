{{-- Native form preview (submit disabled). Expects $this on TemplateDetails. --}}
@php
    $fields = $this->previewFields();
    $showBackToBuilder = $this->isDraftPreview();
@endphp

<section class="physio-section-card template-preview-card" aria-labelledby="template-preview-form-heading">
    <header class="template-preview-heading physio-section-card__head">
        <div class="template-preview-heading__inner">
            <p class="template-preview-heading__kicker">Form preview</p>
            <h2 id="template-preview-form-heading" class="template-preview-heading__title" title="{{ $this->templateName() }}">{{ $this->templateName() }}</h2>
            @if ($this->templateDescription() !== 'No description provided yet.')
                <p class="template-preview-heading__desc">{{ $this->templateDescription() }}</p>
            @endif
        </div>
    </header>

    <div class="template-preview">
        @if ($fields->isEmpty())
            <div class="template-details-empty">
                <p class="template-details-empty-title">No questions to preview yet</p>
                <p class="template-details-empty-copy">Add at least one question in the builder to preview this template.</p>
            </div>
        @else
            <div class="tpl-fillout-body template-preview-fields" aria-label="Template preview form">
                @foreach ($fields as $index => $field)
                    @php
                        $fieldType = (string) ($field->type ?? '');
                        $needsOptions = in_array($fieldType, ['select', 'multiselect'], true);
                        $fieldId = isset($field->id) ? (int) $field->id : (int) $index;
                        $fieldKey = 'preview-'.$index;
                    @endphp
                    @include('filament.physio.templates.partials.template-field-render', [
                        'field' => $field,
                        'fieldId' => $fieldId,
                        'fieldKey' => $fieldKey,
                        'mode' => 'display',
                        'disabled' => true,
                        'fieldValue' => null,
                        'selectedScale' => '',
                        'options' => $needsOptions ? $this->previewOptionsForField($field) : [],
                        'scaleConfig' => $fieldType === 'scale'
                            ? $this->previewScaleForField($field)
                            : ['min' => 0, 'max' => 10, 'step' => 1],
                        'gridConfig' => $fieldType === 'grid'
                            ? $this->previewGridForField($field)
                            : ['rows' => [], 'columns' => [], 'input' => ['type' => 'number', 'min' => 0, 'max' => 100, 'suffix' => null]],
                        'hasError' => false,
                        'errorMessage' => null,
                        'wireKey' => 'preview-field-'.$fieldKey,
                    ])
                @endforeach
            </div>
        @endif

        <div class="template-preview-footer">
            <p class="template-preview-note">Submit is disabled in preview mode.</p>
            <div class="template-preview-footer-actions">
                @if ($showBackToBuilder)
                    <a href="{{ $this->backUrl() }}" class="template-details-secondary-btn" wire:navigate="false">{{ $this->backLabel() }}</a>
                @endif
                <button type="button" class="template-preview-submit" disabled>Submit form</button>
            </div>
        </div>
    </div>
</section>
